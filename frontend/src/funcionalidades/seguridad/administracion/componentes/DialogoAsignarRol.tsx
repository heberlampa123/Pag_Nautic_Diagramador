import { useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { leerErrores } from '../../errores'
import type { TipoAmbito } from '../../tipos'
import { useAccionesUsuario, useRoles } from '../hooks'
import type { UsuarioAdmin } from '../tipos'
import { SelectorAmbito } from './SelectorAmbito'

interface Props {
  usuario: UsuarioAdmin
  abierto: boolean
  alCerrar: () => void
}

/** Asigna un rol al usuario en un ámbito (RF-02). */
export function DialogoAsignarRol({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar}>
      <Campos {...props} />
    </DialogoFormulario>
  )
}

function Campos({ usuario, alCerrar }: Omit<Props, 'abierto'>) {
  const [rolId, setRolId] = useState<string | null>(null)
  const [tipo, setTipo] = useState<TipoAmbito>('institucion')
  const [ambitoId, setAmbitoId] = useState<string | null>(null)
  const roles = useRoles()
  const { asignar } = useAccionesUsuario(usuario.id)
  const errores = asignar.error ? leerErrores(asignar.error) : null
  const rol = roles.data?.find((r) => String(r.id) === rolId)

  return (
    <Formulario
      id="form-asignar"
      titulo="Asignar rol"
      descripcion={`A ${usuario.nombre}. El rol se aplica en el ámbito elegido y en todo lo que contiene.`}
      enviar="Asignar"
      deshabilitado={asignar.isPending || !rolId || (tipo !== 'institucion' && !ambitoId)}
      error={errores?.general}
      alEnviar={() =>
        asignar.mutate(
          { rol_id: Number(rolId), ambito_tipo: tipo, ambito_id: tipo === 'institucion' ? null : Number(ambitoId) },
          {
            onSuccess: (a) => {
              toast.success(`Rol ${a.rol} asignado en ${a.ambito_nombre}.`)
              alCerrar()
            },
          },
        )
      }
      alCerrar={alCerrar}
    >
      <CampoSeleccion
        id="rol"
        etiqueta="Rol"
        items={(roles.data ?? []).map((r) => ({ value: String(r.id), label: r.nombre }))}
        valor={rolId}
        alCambiar={setRolId}
        error={errores?.campos.rol_id}
      />
      {rol?.descripcion && <p className="-mt-1 text-sm text-muted-foreground">{rol.descripcion}</p>}
      <SelectorAmbito
        tipo={tipo}
        ambitoId={ambitoId}
        alCambiar={(t, a) => {
          setTipo(t)
          setAmbitoId(a)
        }}
        errores={errores?.campos}
      />
    </Formulario>
  )
}
