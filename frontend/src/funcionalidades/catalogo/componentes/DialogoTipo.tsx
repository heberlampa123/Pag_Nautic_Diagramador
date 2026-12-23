import { useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useDetalle } from '@/hooks/useDetalle'
import { useCategorias, useGuardarTipo } from '../hooks'
import type { DatosTipo, TipoDispositivo } from '../tipos'
import { aEdicion, EditorAtributos, type AtributoEnEdicion } from './EditorAtributos'
import { SelectorIcono } from './SelectorIcono'

interface Props {
  abierto: boolean
  /** Con sus atributos cargados; sin él, se registra uno nuevo. */
  tipo?: TipoDispositivo
  /** Categoría propuesta para uno nuevo. */
  categoriaId?: number
  alCerrar: () => void
}

/** Alta y edición de un tipo con sus atributos (RF-08). */
export function DialogoTipo({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar} ancha>
      <Campos {...props} />
    </DialogoFormulario>
  )
}

type Datos = Omit<DatosTipo, 'atributos'> & { atributos: AtributoEnEdicion[] }

function Campos({ tipo, categoriaId, alCerrar }: Omit<Props, 'abierto'>) {
  const { abrir } = useDetalle()
  const categorias = useCategorias()
  const guardado = useGuardarTipo()
  const [f, setF] = useState<Datos>({
    categoria_dispositivo_id: tipo?.categoria.id ?? categoriaId ?? null,
    nombre: tipo?.nombre ?? '',
    icono: tipo?.icono ?? null,
    es_pasivo: tipo?.es_pasivo ?? false,
    es_rack: tipo?.es_rack ?? false,
    prefijo_nombre: tipo?.prefijo_nombre ?? null,
    atributos: (tipo?.atributos ?? []).map(aEdicion),
  })
  const errores = guardado.error ? leerErrores(guardado.error) : null
  const cambiar = (cambio: Partial<Datos>) => setF((d) => ({ ...d, ...cambio }))

  function guardar() {
    const datos: DatosTipo = {
      ...f,
      prefijo_nombre: f.prefijo_nombre || null,
      atributos: f.atributos.map(({ id: atributoId, etiqueta, tipo_dato, obligatorio, opciones }) => ({
        id: atributoId,
        etiqueta,
        tipo_dato,
        obligatorio,
        opciones:
          tipo_dato === 'lista'
            ? opciones
                .split(',')
                .map((o) => o.trim())
                .filter(Boolean)
            : null,
      })),
    }
    guardado.mutate(
      { id: tipo?.id, datos },
      {
        onSuccess: (t) => {
          if (tipo) toast.success(`Tipo «${t.nombre}» guardado.`)
          else toast.success(`Tipo «${t.nombre}» registrado.`, { action: { label: 'Ver detalles', onClick: () => abrir('tipo', t.id) } })
          alCerrar()
        },
      },
    )
  }

  return (
    <Formulario
      id="form-tipo"
      titulo={tipo ? 'Editar tipo' : 'Registrar tipo'}
      descripcion="Los atributos técnicos se piden al registrar un equipo de este tipo, en el orden que aparecen."
      enviar={tipo ? 'Guardar' : 'Registrar'}
      deshabilitado={guardado.isPending}
      error={errores?.general}
      alEnviar={guardar}
      alCerrar={alCerrar}
    >
      <div className="grid items-start gap-3 sm:grid-cols-2">
        <CampoFormulario
          id="nombre"
          etiqueta="Nombre"
          autoFocus={!tipo}
          value={f.nombre}
          error={errores?.campos.nombre}
          onChange={(e) => cambiar({ nombre: e.target.value })}
        />
        <CampoSeleccion
          id="categoria"
          etiqueta="Categoría"
          items={(categorias.data ?? []).map((c) => ({ value: String(c.id), label: c.nombre }))}
          valor={f.categoria_dispositivo_id ? String(f.categoria_dispositivo_id) : null}
          alCambiar={(v) => cambiar({ categoria_dispositivo_id: Number(v) })}
          error={errores?.campos.categoria_dispositivo_id}
        />
        <CampoFormulario
          id="prefijo_nombre"
          etiqueta="Prefijo para los nombres (opcional)"
          placeholder="SW"
          maxLength={10}
          value={f.prefijo_nombre ?? ''}
          error={errores?.campos.prefijo_nombre}
          onChange={(e) => cambiar({ prefijo_nombre: e.target.value.toUpperCase() })}
        />
      </div>
      <SelectorIcono valor={f.icono} alCambiar={(icono) => cambiar({ icono })} error={errores?.campos.icono} />
      <div className="grid gap-2">
        <Label className="font-normal">
          <Checkbox checked={f.es_pasivo} disabled={f.es_rack} onCheckedChange={(v) => cambiar({ es_pasivo: v === true })} />
          Elemento pasivo: sus puertos tienen cara frontal y posterior (patch panel, ODF)
        </Label>
        <Label className="font-normal">
          <Checkbox checked={f.es_rack} disabled={f.es_pasivo} onCheckedChange={(v) => cambiar({ es_rack: v === true })} />
          Rack o gabinete: aloja otros equipos
        </Label>
        {(errores?.campos.es_pasivo ?? errores?.campos.es_rack) && (
          <p className="text-sm text-destructive">{errores?.campos.es_pasivo ?? errores?.campos.es_rack}</p>
        )}
      </div>
      <h3 className="mt-1 text-sm font-semibold">Atributos técnicos</h3>
      <EditorAtributos atributos={f.atributos} alCambiar={(atributos) => cambiar({ atributos })} errores={errores?.campos} />
    </Formulario>
  )
}
