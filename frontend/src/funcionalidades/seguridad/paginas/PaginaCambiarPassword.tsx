import { useState, type ChangeEvent, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { Alert, AlertDescription } from '@/componentes/ui/alert'
import { Button } from '@/componentes/ui/button'
import { CampoFormulario } from '../componentes/CampoFormulario'
import { PantallaAcceso } from '../componentes/PantallaAcceso'
import { leerErrores } from '../errores'
import { useCambiarPassword, useCerrarSesion, useSesion } from '../hooks/useSesion'

export default function PaginaCambiarPassword() {
  const navegar = useNavigate()
  const { usuario } = useSesion()
  const cambio = useCambiarPassword()
  const cierre = useCerrarSesion()
  const [datos, setDatos] = useState({ password_actual: '', password: '', password_confirmation: '' })
  const errores = cambio.error ? leerErrores(cambio.error) : null
  const obligatorio = usuario?.debe_cambiar_password

  const actualizar = (campo: keyof typeof datos) => (e: ChangeEvent<HTMLInputElement>) =>
    setDatos((d) => ({ ...d, [campo]: e.target.value }))

  function enviar(evento: FormEvent) {
    evento.preventDefault()
    cambio.mutate(datos, { onSuccess: () => navegar('/', { replace: true }) })
  }

  return (
    <PantallaAcceso
      titulo="Cambiar contraseña"
      descripcion={obligatorio ? 'Elija su propia contraseña para continuar: mínimo 8 caracteres, con letras y números.' : 'Mínimo 8 caracteres, con letras y números.'}
    >
      <form onSubmit={enviar} className="grid gap-4" noValidate>
        {errores?.general && (
          <Alert variant="destructive" role="alert">
            <AlertDescription>{errores.general}</AlertDescription>
          </Alert>
        )}
        <CampoFormulario
          id="password_actual"
          etiqueta={obligatorio ? 'Contraseña temporal que le entregaron' : 'Contraseña actual'}
          type="password"
          autoComplete="current-password"
          autoFocus
          value={datos.password_actual}
          error={errores?.campos.password_actual}
          onChange={actualizar('password_actual')}
        />
        <CampoFormulario
          id="password"
          etiqueta="Nueva contraseña"
          type="password"
          autoComplete="new-password"
          value={datos.password}
          error={errores?.campos.password}
          onChange={actualizar('password')}
        />
        <CampoFormulario
          id="password_confirmation"
          etiqueta="Confirmar nueva contraseña"
          type="password"
          autoComplete="new-password"
          value={datos.password_confirmation}
          onChange={actualizar('password_confirmation')}
        />
        <Button type="submit" size="lg" className="mt-1 h-10" disabled={cambio.isPending}>
          {cambio.isPending ? 'Guardando…' : 'Cambiar contraseña'}
        </Button>
        {obligatorio ? (
          <Button type="button" variant="ghost" onClick={() => cierre.mutate()}>
            Cerrar sesión
          </Button>
        ) : (
          <Button type="button" variant="ghost" onClick={() => navegar(-1)}>
            Cancelar
          </Button>
        )}
      </form>
    </PantallaAcceso>
  )
}
