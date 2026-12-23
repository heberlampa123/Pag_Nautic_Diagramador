import { memo, useEffect, useMemo, useRef, useState } from 'react'
import {
  Background,
  ConnectionMode,
  Controls,
  Handle,
  Panel,
  Position,
  ReactFlow,
  type Node,
  type NodeProps,
  type ReactFlowInstance,
  useNodesState,
  type XYPosition,
} from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import { useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { Save } from 'lucide-react'
import { toast } from 'sonner'
import { PaginaNoEncontrada, PaginaSinAcceso } from '@/componentes/comunes/PaginasEstado'
import { Button } from '@/componentes/ui/button'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/componentes/ui/alert-dialog'
import { claveDiagramaLogico, useDiagramaLogico, useEliminarEnlaceLogico, useGuardarDiagramaLogico } from '../hooks'
import type { DiagramaLogico, NodoLogico } from '../tipos'
import { BarraHerramientas, leerEquipoArrastrado, llevaEquipo } from './BarraHerramientas'
import { useMostrarInterfaces } from '../preferencias'
import { useCableado } from './Cableado'
import { aristasWifi, Cable, COLOR_MEDIO, type AristaCable } from './ElementosDiagrama'
import { PanelEnlaceLogico } from './PanelEnlaceLogico'
import { useAtajos } from '@/hooks/useAtajos'
import { AtajosVista } from './AtajosVista'
import { useDeshacerArrastre } from '../deshacer'
import { BotonesDiagrama, BotonInterfaces, BotonOrdenar } from './BotonesDiagrama'
import { AyudaModo, BarraModos, clasesModo, LIENZO_MODOS, useModoHerramienta, useNodosDelModo, verDetalles } from './ModosHerramienta'
import { ExportarDiagrama } from '../exportar'
import { EnBarra } from '../ranuras'
import { PanelEquipo } from './PanelEquipo'
import { PanelPrueba } from './PanelPrueba'
import { RecorridoPing } from './RecorridoPing'
import { usePrueba } from '../prueba'
import { cn } from '@/lib/utils'

const PASO = { x: 130, y: 130 }
const MANIJA = '!size-full !min-w-0 !rounded-md !border-0 !bg-transparent !transform-none !inset-0 !pointer-events-none'

type DatosEquipo = { nodo: NodoLogico; cableando: boolean }
type NodoEquipo = Node<DatosEquipo, 'equipo'>
type NodoDiagrama = NodoEquipo

const Equipo = memo(function Equipo({ data, selected }: NodeProps<NodoEquipo>) {
  const { nodo } = data
  const Icono = iconoDeTipo(nodo.tipo.icono)
  const tono = tonoDeTipo(nodo.tipo.icono)
  return (
    <div
      className={`flex w-24 flex-col items-center gap-0.5 ${nodo.externo ? 'opacity-60' : ''}`}
      title={`${nodo.nombre} · ${nodo.tipo.nombre}`}
    >
      <span
        className={`relative flex size-12 items-center justify-center rounded-xl border-2 shadow-sm ${tono.fondo} ${selected ? 'border-primary ring-4 ring-primary/30' : 'border-border'} ${data.cableando ? 'cursor-crosshair' : ''}`}
      >
        <Icono className={`size-7 ${tono.icono}`} aria-hidden />
        <Handle type="source" position={Position.Top} className={MANIJA} isConnectable={false} />
      </span>
      <span className={`max-w-24 truncate rounded bg-canvas/80 px-0.5 text-[11px] leading-tight font-medium ${nodo.visible ? '' : 'italic'}`}>{nodo.nombre}</span>
      {nodo.ip && <span className="rounded bg-canvas/80 px-0.5 font-mono text-[10px] leading-none text-muted-foreground">{nodo.ip}</span>}
    </div>
  )
})

const TIPOS_NODO = { equipo: Equipo }
const TIPOS_ARISTA = { cable: Cable }

/** Disposición automática: los del ambiente en cuadrícula y los de otros ambientes en una fila arriba. */
function automatica(d: DiagramaLogico): Map<number, XYPosition> {
  const pos = new Map<number, XYPosition>()
  const externos = d.nodos.filter((n) => n.externo)
  const propios = d.nodos.filter((n) => !n.externo)
  externos.forEach((n, i) => pos.set(n.id, { x: i * PASO.x, y: 0 }))
  const columnas = Math.max(3, Math.ceil(Math.sqrt(propios.length)))
  const arriba = externos.length ? PASO.y + 40 : 0
  propios.forEach((n, i) => pos.set(n.id, { x: (i % columnas) * PASO.x, y: arriba + Math.floor(i / columnas) * PASO.y }))
  return pos
}

function construirEquipos(d: DiagramaLogico, previas: Map<string, XYPosition>, reordenar: boolean, cableando: boolean): NodoEquipo[] {
  const auto = automatica(d)
  return d.nodos.map((n) => ({
    id: `d${n.id}`,
    type: 'equipo' as const,
    position:
      (!reordenar && previas.get(`d${n.id}`)) || (!reordenar && n.x !== null && n.y !== null ? { x: n.x, y: n.y! } : auto.get(n.id)!),
    draggable: d.puede_editar && !cableando,
    data: { nodo: n, cableando },
  }))
}

function construirAristas(d: DiagramaLogico, enlaceElegido: number | null, interfaces: boolean): AristaCable[] {
  const paralelos = new Map<string, number>()
  const separacion = (a: number, b: number) => {
    const clave = [a, b].sort((x, y) => x - y).join('-')
    const i = paralelos.get(clave) ?? 0
    paralelos.set(clave, i + 1)
    return i * 22
  }
  // Enlaces del modo lógico: color por tipo de cable y el puerto en cada extremo.
  const logicos = (d.enlaces_logicos ?? []).map((e) => ({
    id: `l${e.id}`,
    source: `d${e.a}`,
    target: `d${e.b}`,
    type: 'cable' as const,
    zIndex: 2,
    data: {
      color: COLOR_MEDIO[e.tipo_cable.medio] ?? '#475569',
      punteada: false,
      desplazamiento: separacion(e.a, e.b),
      etiquetaOrigen: interfaces ? e.puerto_a : null,
      etiquetaDestino: interfaces ? e.puerto_b : null,
      resaltado: e.id === enlaceElegido,
    },
  }))
  return [...logicos, ...aristasWifi(d.inalambricos, true)]
}

/**
 * Modo lógico del ambiente (RF-25): un área de trabajo libre con los equipos, traídos
 * de cualquier piso, unidos directamente por enlaces lógicos (cable → equipo → puerto → equipo → puerto).
 * Cada equipo muestra su IP manual, que se pone en su detalle.
 */
export function DiagramaLogicoAmbiente({ ambienteId }: { ambienteId: number }) {
  const { data: diagrama, error, isPending } = useDiagramaLogico(ambienteId)
  const guardar = useGuardarDiagramaLogico(ambienteId)
  const cliente = useQueryClient()
  const [nodos, setNodos, alCambiarNodos] = useNodesState<NodoDiagrama>([])
  const [sucio, setSucio] = useState(false)
  const arrastre = useDeshacerArrastre(setNodos, () => setSucio(true))
  // Puntero (ver descripción), mano (mover equipos) o borrar enlace (clic en una línea).
  const [modo, setModo] = useModoHerramienta(!!diagrama?.puede_editar)
  const probando = modo === 'probar'
  const prueba = usePrueba(probando)
  const nodosDelModo = useNodosDelModo(nodos, modo)
  const [aQuitar, setAQuitar] = useState<{ id: number; titulo: string } | null>(null)
  const eliminarEnlace = useEliminarEnlaceLogico()
  const [reordenar, setReordenar] = useState(false)
  const [elegido, setElegido] = useState<number | null>(null)
  const [enlace, setEnlace] = useState<number | null>(null)
  const [rf, setRf] = useState<ReactFlowInstance<NodoDiagrama, AristaCable> | null>(null)
  const contenedor = useRef<HTMLDivElement>(null)
  const cableado = useCableado(contenedor, 'logico')
  // Tomar un cable vuelve al puntero; cambiar a mano o borrar suelta el cable.
  const { setCable } = cableado
  useEffect(() => {
    if (cableado.cable) setModo('seleccionar')
  }, [cableado.cable, setModo])
  useEffect(() => {
    if (modo !== 'seleccionar') setCable(null)
    if (modo === 'probar') {
      setElegido(null)
      setEnlace(null)
    }
  }, [modo, setCable])
  const cableando = !!cableado.cable

  useEffect(() => {
    if (!diagrama) return
    setNodos((previos) => {
      // Se conservan las posiciones en pantalla (también al agregar un equipo o un enlace).
      return construirEquipos(diagrama, new Map(previos.map((n) => [n.id, n.position])), reordenar, cableando)
    })
    if (reordenar) setReordenar(false)
  }, [diagrama, reordenar, cableando, setNodos])

  const [interfaces, setInterfaces] = useMostrarInterfaces()
  const aristas = useMemo(() => (diagrama ? construirAristas(diagrama, enlace, interfaces) : []), [diagrama, enlace, interfaces])

  useAtajos('Cambios', [
    {
      teclas: 'Ctrl+S',
      texto: 'Guardar cambios',
      activo: !!diagrama?.puede_editar,
      enCampos: true,
      accion: () => {
        if (guardar.isPending) return
        if (sucio) guardarDisposicion()
        else toast.info('No hay cambios por guardar.', { id: 'guardar' })
      },
    },
    { teclas: 'Supr', texto: 'Quitar el enlace elegido', activo: !!diagrama?.puede_editar, accion: () => enlace && pedirQuitar(enlace) },
  ])

  if (isAxiosError(error) && error.response?.status === 403) return <PaginaSinAcceso />
  if (isAxiosError(error) && error.response?.status === 404) return <PaginaNoEncontrada />

  const nodo = diagrama?.nodos.find((n) => n.id === elegido)

  function pedirQuitar(id: number) {
    const l = diagrama?.enlaces_logicos?.find((x) => x.id === id)
    const nombre = (equipo: number) => diagrama?.nodos.find((n) => n.id === equipo)?.nombre ?? '—'
    if (l) setAQuitar({ id: l.id, titulo: `${nombre(l.a)} ${l.puerto_a} ↔ ${nombre(l.b)} ${l.puerto_b}` })
  }

  function posicionesActuales() {
    return Object.fromEntries(
      nodos
        .filter((n) => n.type === 'equipo')
        .map((n) => [Number(n.id.slice(1)), { x: Math.round(n.position.x), y: Math.round(n.position.y) }]),
    )
  }

  function guardarDisposicion(agregados?: number[], extra?: Record<number, { x: number; y: number }>, aviso = 'Disposición guardada.') {
    guardar.mutate(
      { version: diagrama!.version, posiciones: { ...posicionesActuales(), ...extra }, agregados },
      {
        onSuccess: () => {
          setSucio(false)
          toast.success(aviso)
        },
        onError: (e) => {
          toast.error(mensajeError(e))
          if (isAxiosError(e) && e.response?.status === 409) {
            setSucio(false)
            void cliente.invalidateQueries({ queryKey: claveDiagramaLogico(ambienteId) })
          }
        },
      },
    )
  }

  return (
    <div className="flex h-full flex-col">
      <EnBarra>
        {diagrama?.puede_editar && sucio && (
          <Button size="sm" disabled={guardar.isPending} onClick={() => guardarDisposicion()}>
            <Save /> {guardar.isPending ? 'Guardando…' : 'Guardar cambios'}
          </Button>
        )}
      </EnBarra>
      <div className="flex min-h-0 flex-1 flex-col overflow-hidden bg-muted/30">
        {isPending ? (
          <p className="p-4 text-sm text-muted-foreground">Cargando…</p>
        ) : (
          diagrama && (
            <>
              <AyudaModo
                modo={modo}
                cable={cableando}
                puntero={diagrama.puede_editar ? 'Elija un cable a la izquierda para enlazar' : undefined}
                puedeMover={diagrama.puede_editar}
              />
              <div ref={contenedor} className="relative min-h-0 flex-1" onMouseMove={cableado.alMoverRaton}>
                <ReactFlow<NodoDiagrama, AristaCable>
                  className={cn(clasesModo(modo), prueba.resultado && 'con-recorrido')}
                  {...LIENZO_MODOS}
                  nodesDraggable={modo === 'mano'}
                  elementsSelectable={!probando}
                  nodes={nodosDelModo}
                  edges={aristas}
                  onNodesChange={alCambiarNodos}
                  onInit={setRf}
                  nodeTypes={TIPOS_NODO}
                  edgeTypes={TIPOS_ARISTA}
                  connectionMode={ConnectionMode.Loose}
                  nodesConnectable={false}
                  edgesFocusable={false}
                  onNodeDragStart={arrastre.onNodeDragStart}
                  onNodeDragStop={(e, n, ns) => {
                    arrastre.onNodeDragStop(e, n, ns)
                    setSucio(true)
                  }}
                  onNodeClick={(e, n) => {
                    const real = diagrama.nodos.find((d) => `d${d.id}` === n.id)
                    if (probando && real) prueba.elegirEquipo(real)
                    if (!verDetalles(modo) || !n.id.startsWith('d')) return
                    if (real && cableado.clicEnEquipo(real, e)) return
                    setElegido(Number(n.id.slice(1)))
                    setEnlace(null)
                  }}
                  onEdgeClick={(_, e) => {
                    if (!e.id.startsWith('l') || probando) return
                    if (modo === 'borrar') {
                      pedirQuitar(Number(e.id.slice(1)))
                      return
                    }
                    setEnlace(Number(e.id.slice(1)))
                    setElegido(null)
                  }}
                  onPaneClick={() => {
                    setElegido(null)
                    setEnlace(null)
                  }}
                  onDragOver={(e) => {
                    if (!llevaEquipo(e) || !diagrama.puede_editar) return
                    e.preventDefault()
                    e.dataTransfer.dropEffect = 'copy'
                  }}
                  onDrop={(e) => {
                    e.preventDefault()
                    const d = leerEquipoArrastrado(e)
                    if (!d || !rf) return
                    if (diagrama.nodos.some((n) => n.id === d.id)) {
                      toast.info(`${d.nombre} ya está en el diagrama.`)
                      return
                    }
                    const p = rf.screenToFlowPosition({ x: e.clientX, y: e.clientY })
                    guardarDisposicion(
                      [...diagrama.agregados, d.id],
                      { [d.id]: { x: Math.round(p.x - 48), y: Math.round(p.y - 24) } },
                      `${d.nombre} agregado al diagrama.`,
                    )
                  }}
                  deleteKeyCode={null}
                  fitView
                  fitViewOptions={{ padding: 0.2, maxZoom: 1.4 }}
                  minZoom={0.2}
                  proOptions={{ hideAttribution: true }}
                >
                  <Background gap={24} />
                  <ExportarDiagrama />
                  <Controls showInteractive={false} />
                  <AtajosVista ajuste={{ padding: 0.2, maxZoom: 1.4 }} />
                  <Panel position="center-left">
                    <BarraModos modo={modo} alCambiar={setModo} puedeBorrar={diagrama.puede_editar} />
                  </Panel>
                  <Panel position="top-left" className="grid justify-items-start gap-2">
                    <BotonesDiagrama>
                      <BotonInterfaces activo={interfaces} alCambiar={setInterfaces} />
                      {diagrama.puede_editar && (
                        <BotonOrdenar
                          onClick={() => {
                            setReordenar(true)
                            setSucio(true)
                          }}
                        />
                      )}
                    </BotonesDiagrama>
                    {diagrama.nodos.length === 0 && (
                      <p className="text-xs text-muted-foreground">Sin equipos activos: arrástrelos desde la pestaña «Equipos» de la izquierda.</p>
                    )}
                  </Panel>
                  {probando && (
                    <>
                      <RecorridoPing prueba={prueba} />
                      <PanelPrueba prueba={prueba} alCerrar={() => setModo('seleccionar')} />
                    </>
                  )}
                  {enlace && (
                    <Panel position="top-right" className="max-h-[85%] w-72 overflow-auto rounded-md border bg-background p-3 shadow-md">
                      <PanelEnlaceLogico id={enlace} editable={diagrama.puede_editar} alCerrar={() => setEnlace(null)} />
                    </Panel>
                  )}
                  {nodo && (
                    <Panel
                      position="top-right"
                      className="max-h-[85%] w-[340px] max-w-[calc(100%-2rem)] overflow-auto rounded-xl border bg-background shadow-lg"
                    >
                      <PanelEquipo
                        equipo={{
                          id: nodo.id,
                          nombre: nodo.nombre,
                          tipo: nodo.tipo.nombre,
                          icono: nodo.tipo.icono,
                          estado: nodo.estado,
                          detalle: nodo.ubicacion,
                          visible: nodo.visible,
                        }}
                        alCerrar={() => setElegido(null)}
                        alProbar={() => {
                          prueba.empezar(nodo)
                          setModo('probar')
                        }}
                        puertos={
                          <div className="mt-3 border-t pt-2">
                            <p className="mb-1 text-xs font-medium text-muted-foreground uppercase">Puertos enlazados</p>
                            {enlacesDe(diagrama, nodo.id).length === 0 && (
                              <p className="text-xs text-muted-foreground">Sin enlaces lógicos.</p>
                            )}
                            {enlacesDe(diagrama, nodo.id).map((e) => (
                              <button
                                key={e.id}
                                type="button"
                                className="flex w-full items-center gap-2 rounded px-1 py-0.5 text-left text-xs hover:bg-muted"
                                onClick={() => {
                                  setEnlace(e.id)
                                  setElegido(null)
                                }}
                              >
                                <span
                                  className="inline-block h-1 w-3 rounded"
                                  style={{ background: COLOR_MEDIO[e.tipo_cable.medio] ?? '#64748b' }}
                                />
                                <b>{e.propio}</b> → {e.otro} {e.puertoOtro}
                              </button>
                            ))}
                          </div>
                        }
                      >
                        {nodo.agregado && diagrama.puede_editar && (
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => {
                              setElegido(null)
                              guardarDisposicion(
                                diagrama.agregados.filter((id) => id !== nodo.id),
                                undefined,
                                `${nodo.nombre} quitado del diagrama.`,
                              )
                            }}
                          >
                            Quitar del diagrama
                          </Button>
                        )}
                      </PanelEquipo>
                    </Panel>
                  )}
                </ReactFlow>
                <AlertDialog open={!!aQuitar} onOpenChange={(v) => !v && setAQuitar(null)}>
                  <AlertDialogContent>
                    <AlertDialogHeader>
                      <AlertDialogTitle>Quitar enlace lógico</AlertDialogTitle>
                      <AlertDialogDescription>{aQuitar?.titulo}. Los puertos quedan libres.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                      <AlertDialogCancel>Cancelar</AlertDialogCancel>
                      <AlertDialogAction
                        variant="destructive"
                        disabled={eliminarEnlace.isPending}
                        onClick={() =>
                          aQuitar &&
                          eliminarEnlace.mutate(aQuitar.id, {
                            onSuccess: () => {
                              toast.success('Enlace quitado.')
                              setAQuitar(null)
                              setEnlace(null)
                            },
                            onError: (e) => toast.error(mensajeError(e)),
                          })
                        }
                      >
                        Quitar enlace
                      </AlertDialogAction>
                    </AlertDialogFooter>
                  </AlertDialogContent>
                </AlertDialog>
                {cableado.capa}
              </div>
              <BarraHerramientas
                puedeMover={diagrama.puede_editar}
                puedeConectar={diagrama.puede_editar}
                cable={cableado.cable}
                alElegirCable={cableado.setCable}
                alSoltar="agregar"
              />
            </>
          )
        )}
      </div>
    </div>
  )
}

function enlacesDe(d: DiagramaLogico, id: number) {
  return (d.enlaces_logicos ?? [])
    .filter((e) => e.a === id || e.b === id)
    .map((e) => {
      const propioA = e.a === id
      const otro = d.nodos.find((n) => n.id === (propioA ? e.b : e.a))
      return {
        id: e.id,
        tipo_cable: e.tipo_cable,
        propio: propioA ? e.puerto_a : e.puerto_b,
        otro: otro?.nombre ?? '',
        puertoOtro: propioA ? e.puerto_b : e.puerto_a,
      }
    })
}
