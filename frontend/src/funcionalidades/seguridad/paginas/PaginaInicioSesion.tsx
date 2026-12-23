import { useState, type FormEvent } from 'react'
import { Alert, AlertDescription } from '@/componentes/ui/alert'
import { Button } from '@/componentes/ui/button'
import { CampoFormulario } from '../componentes/CampoFormulario'
import { PantallaAcceso } from '../componentes/PantallaAcceso'
import { leerErrores } from '../errores'
import { useIniciarSesion } from '../hooks/useSesion'

export default function PaginaInicioSesion() {
  const [usuario, setUsuario] = useState('')
  const [password, setPassword] = useState('')
  const inicio = useIniciarSesion()
  const errores = inicio.error ? leerErrores(inicio.error) : null

  function enviar(evento: FormEvent) {
    evento.preventDefault()
    inicio.mutate({ usuario, password }, { onError: () => setPassword('') })
  }

  // El mensaje de credenciales o de bloqueo llega en el campo "usuario".
  const mensaje = errores?.general ?? errores?.campos.usuario

  return (
    <PantallaAcceso titulo="Iniciar sesión" descripcion="Ingrese con su usuario y contraseña institucional.">
      <form onSubmit={enviar} className="grid gap-4" noValidate>
        {mensaje && (
          <Alert variant="destructive" role="alert">
            <AlertDescription>{mensaje}</AlertDescription>
          </Alert>
        )}
        <CampoFormulario
          id="usuario"
          etiqueta="Usuario"
          autoComplete="username"
          autoFocus
          required
          value={usuario}
          onChange={(e) => setUsuario(e.target.value)}
        />
        <CampoFormulario
          id="password"
          etiqueta="Contraseña"
          type="password"
          autoComplete="current-password"
          required
          value={password}
          error={errores?.campos.password}
          onChange={(e) => setPassword(e.target.value)}
        />
        <Button type="submit" size="lg" className="mt-1 h-10" disabled={inicio.isPending || !usuario || !password}>
          {inicio.isPending ? 'Ingresando…' : 'Ingresar'}
        </Button>
      </form>
    </PantallaAcceso>
  )
}
