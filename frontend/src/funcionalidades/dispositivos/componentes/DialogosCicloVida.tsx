import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Alert, AlertDescription } from '@/componentes/ui/alert'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useCambiarCustodio, useCambiarEstado, useCambiarUbicacion } from '../hooks'
import { ESTADOS, type DatosMontaje, type EstadoDispositivo, type FichaDispositivo } from '../tipos'
import { CamposMontaje } from './CamposMontaje'
import { DialogoCambio } from './DialogoCambio'
import { SelectorAmbiente } from './SelectorAmbiente'
import { SelectorCustodio } from './SelectorCustodio'

export type Cambio = 'estado' | 'ubicacion' | 'custodio'

interface Props {
  dispositivo: FichaDispositivo
  cambio: Cambio | null
  alCerrar: () => void
  /** Ubicación y custodio solo dentro de su edificio (topologías); a otro edificio se quita y se vuelve a agregar. */
  soloEdificio?: boolean
}

const SIN_MONTAR: DatosMontaje = { rack_id: null, posicion_rack_u: null, unidades_rack: null }

/** Cambios de estado (RN-33), ubicación (CU-07) y custodio, cada uno con su motivo. */
export function DialogosCicloVida({ dispositivo: d, cambio, alCerrar, soloEdificio = false }: Props) {
  const edificioId = soloEdificio ? d.ubicacion?.edificio_id : undefined
  const [motivo, setMotivo] = useState('')
  const [estado, setEstado] = useState<EstadoDispositivo | null>(null)
  const [referencia, setReferencia] = useState('')
  const [ambienteId, setAmbienteId] = useState<number | null>(null)
  const [montaje, setMontaje] = useState<DatosMontaje>(SIN_MONTAR)
  const [custodioId, setCustodioId] = useState<number | null>(null)
  const estadoM = useCambiarEstado()
  const ubicacionM = useCambiarUbicacion()
  const custodioM = useCambiarCustodio()
  const mutacion = cambio === 'estado' ? estadoM : cambio === 'ubicacion' ? ubicacionM : custodioM
  const leidos = mutacion.error ? leerErrores(mutacion.error) : null
  const errores = leidos?.campos ?? {}

  useEffect(() => {
    if (cambio) {
      setMotivo('')
      setEstado(null)
      setReferencia('')
      setAmbienteId(null)
      setMontaje(SIN_MONTAR)
      setCustodioId(d.custodio?.id ?? null)
      estadoM.reset()
      ubicacionM.reset()
      custodioM.reset()
    }
    // Solo al abrir: reinicia el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cambio])

  const listo = (texto: string) => () => {
    toast.success(texto)
    alCerrar()
  }

  function enviar() {
    if (cambio === 'estado') {
      estadoM.mutate(
        { id: d.id, datos: { estado, motivo, referencia_baja: estado === 'dado_de_baja' ? referencia.trim() || null : null } },
        { onSuccess: listo(`«${d.nombre}» pasó a ${estado ? ESTADOS[estado] : ''}.`) },
      )
    } else if (cambio === 'ubicacion') {
      ubicacionM.mutate({ id: d.id, datos: { ambiente_id: ambienteId, ...montaje, motivo } }, { onSuccess: listo(`«${d.nombre}» trasladado.`) })
    } else {
      custodioM.mutate({ id: d.id, datos: { custodio_id: custodioId, motivo } }, { onSuccess: listo(`Custodio de «${d.nombre}» cambiado.`) })
    }
  }

  const comunes = {
    abierto: !!cambio,
    alCerrar,
    alEnviar: enviar,
    motivo,
    alCambiarMotivo: setMotivo,
    errores,
    general: leidos?.general,
    guardando: mutacion.isPending,
  }

  if (cambio === 'estado') {
    return (
      <DialogoCambio
        {...comunes}
        titulo="Cambiar estado"
        descripcion={`Hoy está «${ESTADOS[d.estado]}». Solo se ofrecen los estados a los que puede pasar.`}
        peligroso={estado === 'dado_de_baja'}
      >
        <CampoSeleccion
          id="nuevo-estado"
          etiqueta="Nuevo estado"
          items={d.estados_siguientes.map((e) => ({ value: e, label: ESTADOS[e] }))}
          valor={estado}
          alCambiar={(v) => setEstado(v as EstadoDispositivo)}
          error={errores.estado}
        />
        {estado === 'dado_de_baja' && (
          <>
            <Alert variant="destructive">
              <AlertDescription>
                La baja es definitiva: el equipo se desmonta del rack y se liberan sus conexiones, IP y VLAN. Conserva su historial. No
                reemplaza el trámite de baja de activos fijos.
              </AlertDescription>
            </Alert>
            <CampoFormulario
              id="referencia-baja"
              etiqueta="Referencia del trámite de activos fijos (opcional)"
              maxLength={100}
              value={referencia}
              error={errores.referencia_baja}
              onChange={(e) => setReferencia(e.target.value)}
            />
          </>
        )}
      </DialogoCambio>
    )
  }

  if (cambio === 'ubicacion') {
    return (
      <DialogoCambio {...comunes} ancho titulo="Cambiar ubicación" descripcion={`Hoy está ${d.ubicacion ? `en ${d.ubicacion.nombre}` : 'por ubicar'}${d.montaje ? `, ${d.montaje.rack.nombre} ${d.montaje.texto}` : ''}.${edificioId ? ' Para llevarlo a otro edificio, quítelo y agréguelo allá.' : ''}`}>
        <div className="grid items-start gap-3 sm:grid-cols-2">
          <SelectorAmbiente
            soloRegistrables={false}
            edificioId={edificioId}
            ambienteId={ambienteId}
            alCambiar={(id) => {
              setAmbienteId(id)
              setMontaje(SIN_MONTAR)
            }}
            error={errores.ambiente_id}
          />
        </div>
        {!d.tipo.es_rack && ambienteId && (
          <CamposMontaje
            ambienteId={ambienteId}
            valor={montaje}
            alCambiar={(c) => setMontaje((m) => ({ ...m, ...c }))}
            unidadesModelo={d.modelo.unidades_rack}
            dispositivoId={d.id}
            errores={errores}
          />
        )}
        {d.tipo.es_rack && (d.ocupacion?.equipos.length ?? 0) > 0 && (
          <p className="text-sm text-muted-foreground">Sus {d.ocupacion!.equipos.length} equipos montados se trasladan con él.</p>
        )}
      </DialogoCambio>
    )
  }

  return (
    <DialogoCambio
      {...comunes}
      titulo="Cambiar custodio"
      descripcion={`${d.custodio ? `Hoy está a cargo de ${d.custodio.nombre_completo}.` : 'Hoy no tiene custodio.'}${edificioId ? ' Se ofrecen los custodios de las unidades de este edificio.' : ''}`}
    >
      <div className="grid items-start gap-3 sm:grid-cols-2">
        <SelectorCustodio custodioId={custodioId} alCambiar={setCustodioId} error={errores.custodio_id} edificioId={edificioId} actual={d.custodio} />
      </div>
    </DialogoCambio>
  )
}
