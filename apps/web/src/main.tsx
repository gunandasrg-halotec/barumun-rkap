// SRS-01, SRS-04
import '@fontsource-variable/inter'
import './style.css'
import { createRoot } from 'react-dom/client'
import { App } from './App'

createRoot(document.getElementById('root')!).render(<App />)
