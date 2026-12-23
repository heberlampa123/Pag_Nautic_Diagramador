import { useEffect, useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { useTiposCable } from '@/funcionalidades/catalogo/hooks'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useConectar, usePuertosDisponibles } from '../hooks'
import { TRAMOS, textoPuerto, type Cara, type Conexion, type Tramo } from '../tipos'
import { BuscadorDispositivo, type DispositivoElegido } from './BuscadorDispositivo'
import { SelectorPuerto } from './SelectorPuerto'

export interface PropuestaConexion {
  origen: DispositivoElegido
  /** Puerto del origen ya elegido en la lista; se propone si sirve para el cable. */
  puertoId?: number
  /** Ya elegido, por ejemplo al unir dos equipos en el diagrama. */
  destino?: DispositivoElegido | null
  /** Conexión que se reemplaza (RF-38). */
  reemplaza?: Conexion | null
}

interface Props {
  propuesta: PropuestaConexion | null
  alCerrar: () => void
  alConectar?: (c: Conexion) => void
}

/** Primero el cable, luego un puerto de cada equipo (CU-09). */
export function DialogoConectar({ propuesta, alCerrar, alConectar }: Props) {
  const cables = useTiposCable()
  const [cable, setCable] = useState<number | null>(null)
  const [tramo, setTramo] = useState<Tramo | null>(null)
  const [destino, setDestino] = useState<DispositivoElegido | null>(null)
  const [a, setA] = useState<{ puerto: number | null; cara: Cara | null }>({ puerto: null, cara: null })
  const [b, setB] = useState<{ puerto: number | null; cara: Cara | null }>({ puerto: null, cara: null })
  const [motivo, setMotivo] = useState('')
  const guardado = useConectar()
  const puertosA = usePuertosDisponibles(propuesta && cable ? propuesta.origen.id : null, cable, tramo)
  const puertosB = usePuertosDisponibles(destino && cable ? destino.id : null, cable, tramo)
  const errores = guardado.error ? leerErrores(guardado.error) : null
  const reemplaza = propuesta?.reemplaza ?? null

  useEffect(() => {
    if (!propuesta) return
    const r = propuesta.reemplaza
    setCable(r?.cable.tipo_id ?? null)
    setTramo(r?.tramo ?? null)
    setDestino(
      propuesta.destino ??
        (r ? { id: r.otro.dispositivo.id, nombre: r.otro.dispositivo.nombre, ubicacion: r.otro.dispositivo.ubicacion } : null),
    )
    setA({ puerto: null, cara: null })
    setB({ puerto: null, cara: null })
    setMotivo('')
    guardado.reset()
    // Solo al abrir: reinicia el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [propuesta])

  // Otro cable o tramo cambia los puertos que sirven y la cara propuesta (RN-43, RN-44).
  useEffect(() => {
    setA({ puerto: null, cara: null })
    setB({ puerto: null, cara: null })
  }, [cable, tramo])

  // Solo mientras no se haya elegido otro.
  useEffect(() => {
    const p = puertosA.data?.puertos.find((x) => x.id === propuesta?.puertoId)
    if (p?.disponible) setA((actual) => (actual.puerto ? actual : { puerto: p.id, cara: p.cara_propuesta }))
  }, [puertosA.data, propuesta])

  function enviar(evento: FormEvent) {
    evento.preventDefault()
    if (!cable || !a.puerto || !b.puerto) return
    guardado.mutate(
      {
        reemplaza: reemplaza?.id ?? null,
        datos: {
          tipo_cable_id: cable,
          tramo,
          a: { interfaz_id: a.puerto, cara: a.cara },
          b: { interfaz_id: b.puerto, cara: b.cara },
          motivo: motivo.trim() || null,
        },
      },
      {
        onSuccess: (c) => {
          toast.success(
            `${c.propio.dispositivo.nombre} ${textoPuerto(c.propio)} ↔ ${c.otro.dispositivo.nombre} ${textoPuerto(c.otro)} conectados.`,
          )
          alCerrar()
          alConectar?.(c)
        },
      },
    )
  }

  const campo = (c: string) => errores?.campos[c]

  return (
    <Dialog open={!!propuesta} onOpenChange={(abierto) => !abierto && alCerrar()} disablePointerDismissal>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{reemplaza ? 'Reemplazar conexión' : 'Conectar'}</DialogTitle>
          <DialogDescription>
            {reemplaza
              ? `La conexión actual (${textoPuerto(reemplaza.propio)} ↔ ${reemplaza.otro.dispositivo.nombre} ${textoPuerto(reemplaza.otro)}) pasa al historial.`
              : 'Se guarda al elegir los dos puertos; los demás datos del cable se completan después.'}
          </DialogDescription>
        </DialogHeader>
        <form id="form-conectar" onSubmit={enviar} className="grid gap-3" noValidate>
          <div className="grid gap-3 sm:grid-cols-2">
            <CampoSeleccion
              id="cable"
              etiqueta="Cable"
              items={(cables.data ?? []).map((c) => ({ value: String(c.id), label: c.nombre }))}
              valor={cable ? String(cable) : null}
              alCambiar={(v) => setCable(Number(v))}
              error={campo('tipo_cable_id')}
            />
            <CampoSeleccion
              id="tramo"
              etiqueta="Tramo (opcional)"
              items={Object.entries(TRAMOS).map(([value, label]) => ({ value, label }))}
              valor={tramo}
              alCambiar={(v) => setTramo(v as Tramo)}
              error={campo('tramo')}
            />
          </div>
          <SelectorPuerto
            id="puerto-a"
            etiqueta={`Puerto de ${propuesta?.origen.nombre ?? ''}`}
            puertos={cable ? puertosA.data?.puertos : undefined}
            cargando={puertosA.isFetching}
            puerto={a.puerto}
            cara={a.cara}
            alCambiar={(puerto, cara) => setA({ puerto, cara })}
            error={campo('a.interfaz_id') ?? campo('a.cara')}
          />
          <BuscadorDispositivo
            id="destino"
            etiqueta="Equipo de destino"
            excluir={propuesta?.origen.id ?? null}
            elegido={destino}
            alElegir={(d) => {
              setDestino(d)
              setB({ puerto: null, cara: null })
            }}
          />
          <SelectorPuerto
            id="puerto-b"
            etiqueta={`Puerto de ${destino?.nombre ?? 'destino'}`}
            puertos={cable && destino ? puertosB.data?.puertos : undefined}
            cargando={puertosB.isFetching}
            puerto={b.puerto}
            cara={b.cara}
            alCambiar={(puerto, cara) => setB({ puerto, cara })}
            error={campo('b.interfaz_id') ?? campo('b.cara')}
          />
          {reemplaza && (
            <div className="grid gap-2">
              <Label htmlFor="motivo-reemplazo">Motivo (opcional)</Label>
              <Textarea id="motivo-reemplazo" value={motivo} onChange={(e) => setMotivo(e.target.value)} />
            </div>
          )}
          {errores?.general && <p className="text-sm text-destructive">{errores.general}</p>}
        </form>
        <DialogFooter>
          <Button variant="outline" onClick={alCerrar}>
            Cancelar
          </Button>
          <Button type="submit" form="form-conectar" disabled={!cable || !a.puerto || !b.puerto || guardado.isPending}>
            {guardado.isPending ? 'Guardando…' : reemplaza ? 'Reemplazar' : 'Conectar'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
