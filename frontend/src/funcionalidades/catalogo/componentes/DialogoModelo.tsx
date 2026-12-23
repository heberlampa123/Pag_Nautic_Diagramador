import { useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useDetalle } from '@/hooks/useDetalle'
import { useGuardarModelo, useMarcas, useTipos } from '../hooks'
import type { DatosModelo, ModeloDispositivo } from '../tipos'
import { EditorPuertos, type PuertoEnEdicion } from './EditorPuertos'

interface Props {
  abierto: boolean
  /** Con sus puertos cargados; sin él, se registra uno nuevo. */
  modelo?: ModeloDispositivo
  /** Marca y tipo propuestos para uno nuevo. */
  marcaId?: number | null
  tipoId?: number | null
  alCerrar: () => void
}

/** Alta y edición de un modelo con sus puertos (RF-09). */
export function DialogoModelo({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar} ancha>
      <Campos {...props} />
    </DialogoFormulario>
  )
}

type Datos = Omit<DatosModelo, 'puertos' | 'unidades_rack'> & { unidades_rack: string; puertos: PuertoEnEdicion[] }

function Campos({ modelo, marcaId, tipoId, alCerrar }: Omit<Props, 'abierto'>) {
  const { abrir } = useDetalle()
  const marcas = useMarcas()
  const tipos = useTipos(null)
  const guardado = useGuardarModelo()
  const [f, setF] = useState<Datos>({
    tipo_dispositivo_id: modelo?.tipo.id ?? tipoId ?? null,
    fabricante_id: modelo?.marca.id ?? marcaId ?? null,
    nombre: modelo?.nombre ?? '',
    unidades_rack: modelo?.unidades_rack?.toString() ?? '',
    puertos: (modelo?.puertos ?? []).map((p) => ({ fila: String(p.id), nombre: p.nombre, medio: p.medio })),
  })
  const errores = guardado.error ? leerErrores(guardado.error) : null
  const tipo = tipos.data?.find((t) => t.id === f.tipo_dispositivo_id)
  const cambiar = (cambio: Partial<Datos>) => setF((d) => ({ ...d, ...cambio }))

  function guardar() {
    const datos: DatosModelo = {
      ...f,
      // Un rack no se monta en otro: no lleva altura.
      unidades_rack: f.unidades_rack && !tipo?.es_rack ? Number(f.unidades_rack) : null,
      puertos: f.puertos.map(({ nombre, medio }) => ({ nombre, medio })),
    }
    guardado.mutate(
      { id: modelo?.id, datos },
      {
        onSuccess: (m) => {
          if (modelo) toast.success(`Modelo «${m.nombre}» guardado.`)
          else toast.success(`Modelo «${m.nombre}» registrado.`, { action: { label: 'Ver detalles', onClick: () => abrir('modelo', m.id) } })
          alCerrar()
        },
      },
    )
  }

  return (
    <Formulario
      id="form-modelo"
      titulo={modelo ? 'Editar modelo' : 'Registrar modelo'}
      descripcion="Los puertos se copian a cada equipo al registrarlo; los cambios no afectan a los ya registrados."
      enviar={modelo ? 'Guardar' : 'Registrar'}
      deshabilitado={guardado.isPending}
      error={errores?.general}
      alEnviar={guardar}
      alCerrar={alCerrar}
    >
      <div className="grid items-start gap-3 sm:grid-cols-2">
        <CampoSeleccion
          id="marca"
          etiqueta="Marca"
          items={(marcas.data ?? []).map((m) => ({ value: String(m.id), label: m.nombre }))}
          valor={f.fabricante_id ? String(f.fabricante_id) : null}
          alCambiar={(v) => cambiar({ fabricante_id: Number(v) })}
          error={errores?.campos.fabricante_id}
        />
        <CampoFormulario
          id="nombre"
          etiqueta="Nombre"
          autoFocus={!modelo}
          placeholder="Catalyst 2960"
          value={f.nombre}
          error={errores?.campos.nombre}
          onChange={(e) => cambiar({ nombre: e.target.value })}
        />
        <CampoSeleccion
          id="tipo"
          etiqueta="Tipo"
          items={(tipos.data ?? []).map((t) => ({ value: String(t.id), label: t.nombre }))}
          valor={f.tipo_dispositivo_id ? String(f.tipo_dispositivo_id) : null}
          alCambiar={(v) => cambiar({ tipo_dispositivo_id: Number(v) })}
          error={errores?.campos.tipo_dispositivo_id}
        />
        {!tipo?.es_rack && (
          <CampoFormulario
            id="unidades_rack"
            etiqueta="Altura en U si se monta en rack (opcional)"
            type="number"
            min={1}
            max={60}
            value={f.unidades_rack}
            error={errores?.campos.unidades_rack}
            onChange={(e) => cambiar({ unidades_rack: e.target.value })}
          />
        )}
      </div>
      <h3 className="mt-1 text-sm font-semibold">Puertos</h3>
      <EditorPuertos
        puertos={f.puertos}
        alCambiar={(puertos) => cambiar({ puertos })}
        tieneCaras={tipo?.es_pasivo ?? false}
        errores={errores?.campos}
      />
    </Formulario>
  )
}
