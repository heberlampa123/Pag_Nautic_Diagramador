import { useState } from 'react'
import { toast } from 'sonner'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { leerErrores } from '../../errores'
import { useRevocarPermisoExcepcional } from '../hooks'
import type { PermisoExcepcional } from '../tipos'

interface Props {
  permiso: PermisoExcepcional
  abierto: boolean
  alCerrar: () => void
}

/** Revoca un permiso excepcional antes de que venza; tiene efecto inmediato. */
export function DialogoRevocarPermiso({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar}>
      <Campos {...props} />
    </DialogoFormulario>
  )
}

function Campos({ permiso, alCerrar }: Omit<Props, 'abierto'>) {
  const [motivo, setMotivo] = useState('')
  const revocar = useRevocarPermisoExcepcional()
  const errores = revocar.error ? leerErrores(revocar.error) : null
  const error = errores?.campos.motivo_revocacion

  return (
    <Formulario
      id="form-revocar"
      titulo="Revocar permiso"
      descripcion={`${permiso.usuario.nombre} pierde «${permiso.permiso.nombre}» de inmediato.`}
      enviar="Revocar"
      peligroso
      deshabilitado={revocar.isPending}
      error={errores?.general}
      alEnviar={() =>
        revocar.mutate(
          { id: permiso.id, motivo },
          {
            onSuccess: () => {
              toast.success('Permiso revocado.')
              alCerrar()
            },
          },
        )
      }
      alCerrar={alCerrar}
    >
      <div className="grid gap-2">
        <Label htmlFor="motivo-revocacion">Motivo</Label>
        <Textarea id="motivo-revocacion" autoFocus value={motivo} aria-invalid={!!error} onChange={(e) => setMotivo(e.target.value)} />
        {error && <p className="text-sm text-destructive">{error}</p>}
      </div>
    </Formulario>
  )
}
