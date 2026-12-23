import { contar } from '@/lib/textos'
import { ArrowRightLeft, Copy, TriangleAlert } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { cn } from '@/lib/utils'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import type { DatosTrasladoPiso } from '../api'
import { useLugares, useResumenPiso, useTrasladarPiso } from '../hooks'
import type { Lugar } from '../tipos'
import { CampoPiso, PISO_PROPUESTO, usePisoElegido } from './CampoPiso'

interface Props {
  piso: Lugar
  abierto: boolean
  alCambiarAbierto: (abierto: boolean) => void
}

type Accion = Exclude<DatosTrasladoPiso['accion'], 'intercambiar'>

const NUEVO = 'nuevo'

const ACCIONES: { valor: Accion; titulo: string; detalle: string; Icono: typeof Copy }[] = [
  { valor: 'trasladar', titulo: 'Trasladar todo', detalle: 'Ambientes, equipos, racks y cables se mudan. Si el destino está ocupado, se intercambian.', Icono: ArrowRightLeft },
  { valor: 'copiar', titulo: 'Copiar distribución', detalle: 'Plano y ambientes con su forma, sin equipos.', Icono: Copy },
]

/**
 * Asistente para mudar o copiar un piso entero a un piso vacío (existente o nuevo),
 * con vista previa de lo que se lleva y aviso de los cables que salen a otros pisos.
 */
export function DialogoTrasladoPiso({ piso, abierto, alCambiarAbierto }: Props) {
  const navegar = useNavigate()
  const sedeActual = piso.ruta?.find((p) => p.nivel === 'sede')?.id ?? 0
  const edificioActual = piso.ruta?.find((p) => p.nivel === 'edificio')?.id ?? 0

  const [accion, setAccion] = useState<Accion>('trasladar')
  const [sede, setSede] = useState(sedeActual)
  const [edificio, setEdificio] = useState(edificioActual)
  const [destino, setDestino] = useState<string | null>(null)
  const [nuevo, setNuevo] = useState(PISO_PROPUESTO)
  const [motivo, setMotivo] = useState('')
  const [renombrar, setRenombrar] = useState(true)
  const [darDeBaja, setDarDeBaja] = useState(false)

  const sedes = useLugares(null, false, abierto)
  const edificios = useLugares(sede ? { nivel: 'sede', id: sede } : null, false, abierto && sede > 0)
  const pisos = useLugares(edificio ? { nivel: 'edificio', id: edificio } : null, false, abierto && edificio > 0)
  const resumen = useResumenPiso(piso.id, abierto)
  const trasladar = useTrasladarPiso()
  const errores = trasladar.error ? leerErrores(trasladar.error) : null

  useEffect(() => {
    if (abierto) {
      setAccion('trasladar')
      setSede(sedeActual)
      setEdificio(edificioActual)
      setDestino(null)
      setNuevo(PISO_PROPUESTO)
      setMotivo('')
      setRenombrar(true)
      setDarDeBaja(false)
      trasladar.reset()
    }
    // Solo al abrir: reinicia el asistente.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [abierto])

  // Copiar solo a pisos vacíos; trasladar a cualquiera: si está ocupado, los pisos se intercambian.
  const otros = (pisos.data ?? []).filter((p) => p.id !== piso.id && !p.dado_de_baja)
  const opciones = accion === 'copiar' ? otros.filter((p) => (p.hijos_count ?? 0) === 0) : otros
  const valido = destino === NUEVO || opciones.some((p) => String(p.id) === destino)
  const primero = opciones.find((p) => (p.hijos_count ?? 0) === 0)
  const destinoElegido = valido ? destino : pisos.data ? (primero ? String(primero.id) : NUEVO) : null
  const esNuevo = destinoElegido === NUEVO
  const pisoNuevo = usePisoElegido(edificio, nuevo, abierto && esNuevo)
  const pisoDestino = otros.find((p) => String(p.id) === destinoElegido)
  const intercambia = accion === 'trasladar' && !!pisoDestino && (pisoDestino.hijos_count ?? 0) > 0
  const enviado: DatosTrasladoPiso['accion'] = intercambia ? 'intercambiar' : accion
  const resumenDestino = useResumenPiso(pisoDestino?.id ?? 0, abierto && intercambia)
  const r = resumen.data
  const rd = resumenDestino.data

  function enviar(evento: FormEvent) {
    evento.preventDefault()
    const datos: DatosTrasladoPiso = { accion: enviado }
    if (esNuevo) {
      if (!pisoNuevo.datos) return
      datos.nuevo_piso = { edificio_id: edificio, ...pisoNuevo.datos }
    } else if (destinoElegido) datos.destino_piso_id = Number(destinoElegido)
    if (enviado === 'trasladar') Object.assign(datos, { motivo, renombrar, dar_de_baja_origen: darDeBaja })
    if (enviado === 'intercambiar') Object.assign(datos, { motivo, renombrar })

    trasladar.mutate(
      { id: piso.id, datos },
      {
        onSuccess: (res) => {
          toast.success(
            enviado === 'intercambiar'
              ? `«${piso.nombre}» y «${res.piso.nombre}» intercambiados: ${contar(res.ambientes, 'ambiente', 'ambientes')} y ${contar(res.dispositivos, 'equipo', 'equipos')}${res.renombrados ? `, ${res.renombrados} renombrados` : ''}.`
              : enviado === 'trasladar'
              ? `Piso trasladado a «${res.piso.nombre}»: ${contar(res.ambientes, 'ambiente', 'ambientes')} y ${contar(res.dispositivos, 'equipo', 'equipos')}${res.renombrados ? `, ${res.renombrados} renombrados` : ''}.`
              : `Distribución copiada a «${res.piso.nombre}»: ${contar(res.ambientes, 'ambiente', 'ambientes')}.`,
          )
          alCambiarAbierto(false)
          navegar(`/infraestructura/piso/${res.piso.id}`)
        },
      },
    )
  }

  const general = errores?.general ?? errores?.campos.accion

  return (
    <Dialog open={abierto} onOpenChange={alCambiarAbierto} disablePointerDismissal>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Copiar o trasladar «{piso.nombre}»</DialogTitle>
          <DialogDescription>A un piso vacío o nuevo, de este u otro edificio; trasladar a un piso ocupado los intercambia.</DialogDescription>
        </DialogHeader>
        <form id="form-traslado-piso" onSubmit={enviar} className="grid gap-4" noValidate>
          <div className="grid grid-cols-2 gap-2">
            {ACCIONES.map(({ valor, titulo, detalle, Icono }) => (
              <button
                key={valor}
                type="button"
                onClick={() => setAccion(valor)}
                aria-pressed={accion === valor}
                className={cn(
                  'grid gap-1 rounded-lg border p-3 text-left text-sm transition-colors',
                  accion === valor ? 'border-primary bg-primary/10' : 'hover:bg-muted',
                )}
              >
                <span className="flex items-center gap-2 font-medium">
                  <Icono className="size-4" /> {titulo}
                </span>
                <span className="text-xs text-muted-foreground">{detalle}</span>
              </button>
            ))}
          </div>

          <div className="grid grid-cols-2 gap-3">
            <CampoSeleccion
              id="sede-destino"
              etiqueta="Sede"
              items={(sedes.data ?? []).map((s) => ({ value: String(s.id), label: s.nombre }))}
              valor={sede ? String(sede) : null}
              alCambiar={(v) => {
                setSede(Number(v))
                setEdificio(0)
                setNuevo(PISO_PROPUESTO)
                setDestino(null)
              }}
            />
            <CampoSeleccion
              id="edificio-destino"
              etiqueta="Edificio"
              items={(edificios.data ?? []).map((e) => ({ value: String(e.id), label: e.nombre }))}
              valor={edificio ? String(edificio) : null}
              alCambiar={(v) => {
                setEdificio(Number(v))
                setNuevo(PISO_PROPUESTO)
                setDestino(null)
              }}
            />
          </div>
          <CampoSeleccion
            id="piso-destino"
            etiqueta="Piso destino"
            items={[
              ...opciones.map((p) => ({
                value: String(p.id),
                label: (p.hijos_count ?? 0) === 0 ? `${p.nombre} (vacío)` : `${p.nombre} (${contar(p.hijos_count!, 'ambiente', 'ambientes')}: se intercambian)`,
              })),
              { value: NUEVO, label: '+ Crear un piso nuevo' },
            ]}
            valor={destinoElegido}
            alCambiar={setDestino}
            deshabilitado={!edificio}
            error={errores?.campos.destino_piso_id ?? errores?.campos['nuevo_piso.edificio_id']}
          />
          {esNuevo && (
            <CampoPiso
              id="piso-nuevo"
              etiqueta="Piso nuevo"
              piso={pisoNuevo}
              alCambiar={(c) => setNuevo((n) => ({ ...n, ...c }))}
              errorNombre={errores?.campos['nuevo_piso.nombre']}
              errorNivel={errores?.campos['nuevo_piso.nivel']}
            />
          )}

          {r && (
            <div className="grid gap-1 rounded-lg bg-muted/60 p-3 text-sm">
              {intercambia ? (
                <>
                  <p>
                    «{piso.nombre}» → «{pisoDestino!.nombre}»: {contar(r.ambientes, 'ambiente', 'ambientes')} y {contar(r.dispositivos, 'equipo', 'equipos')}.
                  </p>
                  {rd && (
                    <p>
                      «{pisoDestino!.nombre}» → «{piso.nombre}»: {contar(rd.ambientes, 'ambiente', 'ambientes')} y {contar(rd.dispositivos, 'equipo', 'equipos')}.
                    </p>
                  )}
                  <p className="text-muted-foreground">Cada piso se lleva sus cables, la forma de sus cables y su plano; nada se mezcla.</p>
                </>
              ) : accion === 'trasladar' ? (
                <p>
                  Se mudan {contar(r.ambientes, 'ambiente', 'ambientes')}, {contar(r.dispositivos, 'equipo', 'equipos')}
                  {r.racks > 0 && ` (${contar(r.racks, 'rack', 'racks')})`} y {contar(r.cables, 'cable', 'cables')}, en el mismo lugar del plano
                  {(r.tiene_fondo || r.tiene_dibujo) && ', con su plano'}.
                </p>
              ) : (
                <p>
                  Se copian {contar(r.ambientes, 'ambiente', 'ambientes')} con su forma{(r.tiene_fondo || r.tiene_dibujo) && ' y el plano'}. Los equipos se quedan
                  aquí.
                </p>
              )}
              {accion === 'trasladar' && !intercambia && r.cables_externos > 0 && (
                <p className="flex items-start gap-2 text-amber-700 dark:text-amber-400">
                  <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                  {contar(r.cables_externos, 'cable sigue', 'cables siguen')} hacia otros pisos (cableado vertical): revíselos después, en la realidad
                  suelen volver a tenderse.
                </p>
              )}
            </div>
          )}

          {accion === 'trasladar' && (
            <>
              <div className="grid gap-2">
                <Label htmlFor="motivo-traslado">Motivo</Label>
                <Textarea
                  id="motivo-traslado"
                  rows={2}
                  placeholder="Ej. Traslado de la UTIC del 2.º al 1.er piso"
                  value={motivo}
                  aria-invalid={!!errores?.campos.motivo}
                  onChange={(e) => setMotivo(e.target.value)}
                />
                {errores?.campos.motivo && <p className="text-sm text-destructive">{errores.campos.motivo}</p>}
              </div>
              <Label className="flex items-center gap-2 font-normal">
                <Checkbox checked={renombrar} onCheckedChange={(v) => setRenombrar(!!v)} />
                Renombrar los equipos según el nuevo piso (si su nombre sigue la nomenclatura)
              </Label>
              {!intercambia && (
                <Label className="flex items-center gap-2 font-normal">
                  <Checkbox checked={darDeBaja} onCheckedChange={(v) => setDarDeBaja(!!v)} />
                  Dar de baja este piso al terminar
                </Label>
              )}
            </>
          )}
          {general && <p className="text-sm text-destructive">{general}</p>}
        </form>
        <DialogFooter>
          <Button variant="outline" onClick={() => alCambiarAbierto(false)}>
            Cancelar
          </Button>
          <Button type="submit" form="form-traslado-piso" disabled={trasladar.isPending || !destinoElegido}>
            {intercambia ? 'Intercambiar pisos' : accion === 'trasladar' ? 'Trasladar piso' : 'Copiar distribución'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
