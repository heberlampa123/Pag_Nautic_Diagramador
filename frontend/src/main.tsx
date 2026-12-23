import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { RouterProvider } from 'react-router-dom'
import { Proveedores } from '@/app/proveedores'
import { rutas } from '@/app/rutas'
import './index.css'

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <Proveedores>
      <RouterProvider router={rutas} />
    </Proveedores>
  </StrictMode>,
)
