import { useState } from 'react'
import { toast } from 'sonner'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { useDetalle } from '@/hooks/useDetalle'
import { CampoFormulario } from '../../componentes/CampoFormulario'
import { leerErrores } from '../../errores'
import type { CodigoPermiso } from '../../tipos'
import { porModulo, ROL_ADMINISTRADOR } from '../estilos'
import { useAccionesRol, useCrearRol, usePermisos } from '../hooks'
import type { DatosRol, Rol } from '../tipos'

interface Props {
  abierto: boolean
  /** Con sus permisos cargados; sin rol, se registra uno nuevo. */
  rol?: Rol
  alCerrar: () => void
}

/** Alta y edición de un rol con sus permisos (RF-33). */
export function DialogoRol({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar} ancha>
      <Campos {...props} />
    </DialogoFormulario>
  )
}

function Campos({ rol, alCerrar }: Omit<Props, 'abierto'>) {
  const { abrir } = useDetalle()
  const permisos = usePermisos()
  const creacion = useCrearRol()
  const { actualizar } = useAccionesRol(rol?.id ?? 0)
  const [datos, setDatos] = useState<DatosRol>({ nombre: rol?.nombre ?? '', descripcion: rol?.descripcion ?? '', permisos: rol?.permisos ?? [] })
  const guardado = rol ? actualizar : creacion
  const errores = guardado.error ? leerErrores(guardado.error) : null
  const esAdministrador = rol?.nombre === ROL_ADMINISTRADOR

  const alternar = (codigo: CodigoPermiso, marcado: boolean) =>
    setDatos((d) => ({ ...d, permisos: marcado ? [...d.permisos, codigo] : d.permisos.filter((c) => c !== codigo) }))

  return (
    <Formulario
      id="form-rol"
      titulo={rol ? 'Editar rol' : 'Registrar rol'}
      descripcion={rol?.es_sistema ? `${rol.nombre}: es un rol predefinido y conserva su nombre.` : 'El ámbito se elige al asignar el rol a un usuario.'}
      enviar={rol ? 'Guardar' : 'Registrar'}
      deshabilitado={guardado.isPending}
      error={errores?.general}
      alEnviar={() =>
        guardado.mutate(datos, {
          onSuccess: (r) => {
            if (rol) toast.success(`Rol «${r.nombre}» guardado.`)
            else toast.success(`Rol «${r.nombre}» registrado.`, { action: { label: 'Ver detalles', onClick: () => abrir('rol', r.id) } })
            alCerrar()
          },
        })
      }
      alCerrar={alCerrar}
    >
      <CampoFormulario
        id="nombre"
        etiqueta="Nombre"
        autoFocus={!rol}
        value={datos.nombre}
        disabled={rol?.es_sistema}
        error={errores?.campos.nombre}
        onChange={(e) => setDatos((d) => ({ ...d, nombre: e.target.value }))}
      />
      <div className="grid gap-2">
        <Label htmlFor="descripcion">Descripción</Label>
        <Textarea id="descripcion" value={datos.descripcion} onChange={(e) => setDatos((d) => ({ ...d, descripcion: e.target.value }))} />
      </div>
      <div className="mt-1 flex flex-wrap items-baseline justify-between gap-2">
        <h3 className="text-sm font-semibold">Permisos</h3>
        <span className="text-xs text-muted-foreground">
          {esAdministrador ? 'El Administrador del sistema conserva siempre todos.' : `${datos.permisos.length} de ${permisos.data?.length ?? 0} elegidos`}
        </span>
      </div>
      {errores?.campos.permisos && <p className="text-sm text-destructive">{errores.campos.permisos}</p>}
      <div className="grid gap-3 sm:grid-cols-2">
        {porModulo(permisos.data).map(([modulo, lista]) => (
          <fieldset key={modulo} className="rounded-xl border bg-card p-3 shadow-xs">
            <legend className="sr-only">{modulo}</legend>
            <p className="mb-2 text-xs text-muted-foreground" aria-hidden>
              {modulo}
            </p>
            <div className="grid gap-2">
              {lista.map((p) => (
                <label key={p.codigo} className="flex items-start gap-2 text-sm">
                  <Checkbox
                    checked={datos.permisos.includes(p.codigo)}
                    disabled={esAdministrador}
                    onCheckedChange={(marcado) => alternar(p.codigo, marcado)}
                    className="mt-0.5"
                  />
                  {p.nombre}
                </label>
              ))}
            </div>
          </fieldset>
        ))}
      </div>
    </Formulario>
  )
}
