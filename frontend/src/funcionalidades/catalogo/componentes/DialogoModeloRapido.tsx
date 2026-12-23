import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useGuardarModelo, useMarcas } from '../hooks'
import type { ModeloDispositivo, TipoDispositivo } from '../tipos'
import { EditorPuertos, type PuertoEnEdicion } from './EditorPuertos'

interface Props {
  tipo: TipoDispositivo | undefined
  abierto: boolean
  alCerrar: () => void
  alCrear: (modelo: ModeloDispositivo) => void
}

/** Alta rápida de un modelo desde el registro de un dispositivo; si la hace un técnico, queda por revisar (RF-50). */
export function DialogoModeloRapido({ tipo, abierto, alCerrar, alCrear }: Props) {
  const tienePermiso = useTienePermiso()
  const marcas = useMarcas()
  const guardado = useGuardarModelo()
  const [marcaId, setMarcaId] = useState<number | null>(null)
  const [nombre, setNombre] = useState('')
  const [unidades, setUnidades] = useState('')
  const [puertos, setPuertos] = useState<PuertoEnEdicion[]>([])
  const errores = guardado.error ? leerErrores(guardado.error) : null

  useEffect(() => {
    if (abierto) {
      setMarcaId(null)
      setNombre('')
      setUnidades('')
      setPuertos([])
      guardado.reset()
    }
    // Solo al abrir: reinicia el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [abierto])

  function enviar() {
    guardado.mutate(
      {
        datos: {
          tipo_dispositivo_id: tipo?.id ?? null,
          fabricante_id: marcaId,
          nombre,
          unidades_rack: unidades && !tipo?.es_rack ? Number(unidades) : null,
          puertos: puertos.map(({ nombre: n, medio }) => ({ nombre: n, medio })),
        },
      },
      {
        onSuccess: (m) => {
          toast.success(
            m.estado_revision === 'por_revisar'
              ? `Modelo «${m.nombre}» registrado; queda por revisar y ya puede usarlo.`
              : `Modelo «${m.nombre}» registrado.`,
          )
          alCrear(m)
          alCerrar()
        },
      },
    )
  }

  return (
    <DialogoFormulario abierto={abierto} alCerrar={alCerrar} ancha>
      <Formulario
        id="form-modelo-rapido"
        titulo={`Registrar modelo de ${tipo?.nombre.toLowerCase()}`}
        descripcion={
          tienePermiso('catalogo.gestionar')
            ? 'Queda aprobado en el catálogo.'
            : 'Queda por revisar: el administrador lo aprobará, corregirá o fusionará con otro.'
        }
        enviar="Registrar"
        deshabilitado={guardado.isPending}
        error={errores?.general}
        alEnviar={enviar}
        alCerrar={alCerrar}
      >
        <div className="grid items-start gap-3 sm:grid-cols-3">
          <CampoSeleccion
            id="marca-rapida"
            etiqueta="Marca"
            items={(marcas.data ?? []).map((m) => ({ value: String(m.id), label: m.nombre }))}
            valor={marcaId ? String(marcaId) : null}
            alCambiar={(v) => setMarcaId(Number(v))}
            error={errores?.campos.fabricante_id}
          />
          <CampoFormulario
            id="nombre-modelo"
            etiqueta="Nombre"
            value={nombre}
            error={errores?.campos.nombre ?? errores?.campos.tipo_dispositivo_id}
            onChange={(e) => setNombre(e.target.value)}
          />
          {!tipo?.es_rack && (
            <CampoFormulario
              id="unidades-modelo"
              etiqueta="Altura en U (opcional)"
              type="number"
              min={1}
              max={60}
              value={unidades}
              error={errores?.campos.unidades_rack}
              onChange={(e) => setUnidades(e.target.value)}
            />
          )}
        </div>
        <EditorPuertos puertos={puertos} alCambiar={setPuertos} tieneCaras={tipo?.es_pasivo ?? false} errores={errores?.campos} />
      </Formulario>
    </DialogoFormulario>
  )
}
