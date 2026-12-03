<?php

namespace App\Integrasi;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

// SRS-20, MCP-01..03, MCP-05..07
final class HttpMcp implements TransportMcp
{
    public function panggil(string $server, string $tool, array $argumen, float $timeout): mixed
    {
        $sumber = match ($server) {
            McpClient::SERVER => 'mcp.pdo',
            McpClient::SERVER_PANEN => 'mcp.panen',
            McpClient::SERVER_PMO => 'mcp.pmo',
            'mekari-jurnal' => 'mcp.mekari',
            default => throw new GalatMcp(503),
        };
        $url = config("{$sumber}.url");
        $token = config("{$sumber}.token");
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) || ! is_string($token) || trim($token) === '') {
            throw new GalatMcp(503);
        }

        $deadline = hrtime(true) + (int) ($timeout * 1e9);
        $post = static function (array $payload, array $headers = []) use ($url, $token, $deadline): Response {
            $sisa = ($deadline - hrtime(true)) / 1e9;
            if ($sisa <= 0) {
                throw new GalatMcp(503, true);
            }

            try {
                return Http::withToken($token)
                    ->accept('application/json, text/event-stream')
                    ->withHeaders($headers)
                    ->withoutRedirecting()
                    ->connectTimeout($sisa)
                    ->timeout($sisa)
                    ->post($url, ['jsonrpc' => '2.0', ...$payload]);
            } catch (ConnectionException $e) {
                $asal = $e->getPrevious();
                $timeout = hrtime(true) >= $deadline || ($asal instanceof ConnectException && ($asal->getHandlerContext()['errno'] ?? 0) === 28);
                throw new GalatMcp(503, $timeout);
            }
        };

        $init = $post([
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-03-26',
                'capabilities' => (object) [],
                'clientInfo' => ['name' => 'barumun-rkap', 'version' => '0.1.0'],
            ],
        ]);
        $versi = $this->hasil($init, 1)['protocolVersion'] ?? null;
        if (! in_array($versi, ['2025-03-26', '2025-06-18', '2025-11-25'], true)) {
            throw new GalatMcp(502);
        }

        $headers = ['MCP-Protocol-Version' => $versi];
        if ($sesi = $init->header('Mcp-Session-Id')) {
            if (! preg_match('/^[\x21-\x7e]+$/D', $sesi)) {
                throw new GalatMcp(502);
            }
            $headers['Mcp-Session-Id'] = $sesi;
        }

        try {
            if ($post(['method' => 'notifications/initialized'], $headers)->status() !== 202) {
                throw new GalatMcp(503);
            }

            $hasil = $this->hasil($post([
                'id' => 2,
                'method' => 'tools/call',
                'params' => ['name' => $tool, 'arguments' => (object) $argumen],
            ], $headers), 2);
        } finally {
            // Sesi server bersifat opsional. Tutup bila server menerbitkannya, tanpa menambah batas waktu.
            $sisa = ($deadline - hrtime(true)) / 1e9;
            if ($sesi && $sisa > 0) {
                try {
                    Http::withToken($token)->withHeaders($headers)->withoutRedirecting()->connectTimeout($sisa)->timeout($sisa)->delete($url);
                } catch (ConnectionException) {
                    // Sesi tetap bisa kedaluwarsa di server.
                }
            }
        }

        if ($hasil['isError'] ?? false) {
            $pesan = $hasil['content'][0]['text'] ?? '';
            throw new GalatMcp(503, false, is_string($pesan) && (bool) preg_match('/unknown tool|tool .*not found|tool not found/i', $pesan));
        }
        if (array_key_exists('structuredContent', $hasil)) {
            return $hasil['structuredContent'];
        }

        $konten = $hasil['content'] ?? null;
        if (! is_array($konten) || count($konten) !== 1 || ($konten[0]['type'] ?? null) !== 'text' || ! is_string($konten[0]['text'] ?? null)) {
            throw new GalatMcp(502);
        }

        return json_decode($konten[0]['text'], true);
    }

    private function hasil(Response $response, int $id): array
    {
        if (! $response->successful()) {
            throw new GalatMcp(503, in_array($response->status(), [408, 504], true));
        }

        $tipe = $response->header('Content-Type');
        $pesan = [];
        if (str_starts_with($tipe, 'text/event-stream')) {
            // Satu POST dapat memuat notifikasi sebelum respons dengan ID yang sesuai.
            $body = str_replace(["\r\n", "\r"], "\n", $response->body());
            foreach (explode("\n\n", $body) as $event) {
                $data = [];
                foreach (explode("\n", $event) as $baris) {
                    if (str_starts_with($baris, 'data:')) {
                        $data[] = preg_replace('/^ /', '', substr($baris, 5), 1);
                    }
                }
                $pesan[] = json_decode(implode("\n", $data), true);
            }
        } elseif (str_starts_with($tipe, 'application/json')) {
            $pesan[] = $response->json();
        }

        foreach ($pesan as $item) {
            if (! is_array($item) || ($item['jsonrpc'] ?? null) !== '2.0' || ($item['id'] ?? null) !== $id) {
                continue;
            }
            if (isset($item['error'])) {
                $pesan = $item['error']['message'] ?? '';
                $absen = $id === 2 && is_string($pesan) && preg_match('/unknown tool|tool .*not found|tool not found/i', $pesan);
                throw new GalatMcp(503, false, (bool) $absen);
            }
            if (is_array($item['result'] ?? null)) {
                return $item['result'];
            }
        }

        throw new GalatMcp(502);
    }
}
