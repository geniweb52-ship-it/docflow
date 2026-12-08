import { QueryClientProvider } from '@tanstack/react-query'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { RouterProvider } from 'react-router'
import { queryClient } from './app/queryClient'
import { router } from './app/router'
import { LoadingBar } from './components/LoadingBar'
import { Toaster } from './components/toast'
import './i18n'
import '@fontsource-variable/inter/wght.css'
import '@fontsource/ibm-plex-mono/500.css'
import './index.css'

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
      <Toaster />
      <LoadingBar />
    </QueryClientProvider>
  </StrictMode>,
)
