import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.tsx'
import { loadVeratagAdminConfig } from './app/config/loadVeratagAdminConfig'

const rootElement = document.getElementById('veratag-admin-root')

if (rootElement !== null) {
  try {
    loadVeratagAdminConfig()
    createRoot(rootElement).render(
      <StrictMode>
        <App />
      </StrictMode>,
    )
  } catch (error) {
    const message =
      error instanceof Error ? error.message : 'Invalid vera[tag] administration configuration.'
    rootElement.textContent = message
    rootElement.setAttribute('role', 'alert')
  }
}
