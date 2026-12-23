import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import type { ReactNode } from 'react'
import { Toaster } from '@/componentes/ui/sonner'
import { CLAVE_SESION } from '@/funcionalidades/seguridad/hooks/useSesion'
import { ProveedorTema } from './tema'

/**
 * Si la sesión expiró (30 min de inactividad) o la cuenta fue desactivada, el backend
 * responde 401 (o 419 si caducó el token CSRF): se borra la sesión y las rutas
 * protegidas llevan al inicio de sesión.
 */
function alFallar(error: unknown) {
  const estado = isAxiosError(error) ? error.response?.status : undefined
  if (estado === 401 || estado === 419) clienteConsultas.setQueryData(CLAVE_SESION, null)
}

/** Un error del cliente (permiso, no existe, validación) no mejora reintentando; uno de red o del servidor, una vez. */
const reintentar = (fallos: number, error: unknown) => {
  const estado = isAxiosError(error) ? error.response?.status : undefined
  return !(estado && estado >= 400 && estado < 500) && fallos < 1
}

const clienteConsultas = new QueryClient({
  queryCache: new QueryCache({ onError: alFallar }),
  mutationCache: new MutationCache({ onError: alFallar }),
  defaultOptions: {
    // Lo recién cargado se reutiliza 30 s al volver a una pantalla; cada cambio propio ya invalida lo que toca.
    queries: { staleTime: 30_000, refetchOnWindowFocus: false, retry: reintentar },
  },
})

export function Proveedores({ children }: { children: ReactNode }) {
  return (
    <ProveedorTema>
      <QueryClientProvider client={clienteConsultas}>
        {children}
        <Toaster richColors position="top-right" />
      </QueryClientProvider>
    </ProveedorTema>
  )
}
