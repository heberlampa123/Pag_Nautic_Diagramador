import { useEffect, useMemo, useRef, useState } from 'react'
import { Background, ConnectionMode, Controls, MiniMap, Panel, ReactFlow, useNodesState, type XYPosition } from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import { useQueries } from '@tanstack/react-query'
import { Radio } from 'lucide-react'
import { Button } from '@/componentes/ui/button'
import { obtenerDiagramaPiso } from '../api'
import { aspectoCable, useColorPor } from '@/funcionalidades/vlans/colores'
import { ColorCables } from '@/funcionalidades/vlans/componentes/ColorCables'
import { enlacesDirectos } from '../disposicion'
import { TAMANO_MINIMAPA, useMostrarInterfaces } from '../preferencias'
import type { CableTopologia, EnlaceInalambrico, NodoTopologia } from '../tipos'
import { aristasWifi, Cable, Equipo, type AristaCable, type NodoEquipo } from './ElementosDiagrama'
import { useAtajos } from '@/hooks/useAtajos'
import { AtajosVista } from './AtajosVista'
import { useDeshacerArrastre } from '../deshacer'
import { ExportarDiagrama } from '../exportar'
import { BotonesDiagrama, BotonInterfaces, BotonOrdenar } from './BotonesDiagrama'
import { BarraFlotante, BotonBarra } from './BarraFlotante'
import { PanelEquipo } from './PanelEquipo'
import { PanelPrueba } from './PanelPrueba'
import { RecorridoPing } from './RecorridoPing'
import { usePrueba } from '../prueba'
import { atenuarEquipos, resaltarVlan } from './SeguirCable'

const TIPOS_NODO = { equipo: Equipo }
const TIPOS_ARISTA = { cable: Cable }
const PASO = { x: 110, y: 150 }
type Posiciones = Record<number, XYPosition>

// Posiciones guardadas por el usuario en este navegador.
const clavePosiciones = (clave: string) => `topologia.logico-general.v2.${clave}`

function leerPosiciones(clave: string): Posiciones {
  try {
    return JSON.parse(localStorage.getItem(clavePosiciones(clave)) ?? '{}') as Posiciones
  } catch {
    return {}
  }
}

interface Contenido {
  nodos: NodoTopologia[]
  cables: CableTopologia[]
  referencias: { ap_id: number; switch_id: number }[]
  inalambricos: EnlaceInalambrico[]
}

/** Une las topologías de varios pisos: un equipo de otro piso deja de ser externo si su piso también está. */
function unir(partes: Contenido[]): Contenido {
  const nodos = new Map<number, NodoTopologia>()
  const cables = new Map<number, CableTopologia>()
  const referencias = new Map<number, { ap_id: number; switch_id: number }>()
  const inalambricos = new Map<number, EnlaceInalambrico>()
  for (const p of partes) {
    for (const n of p.nodos) {
      const previo = nodos.get(n.id)
      if (!previo || (previo.externo && !n.externo)) nodos.set(n.id, n)
    }
    for (const c of p.cables) cables.set(c.id, c)
    for (const r of p.referencias) referencias.set(r.ap_id, r)
    for (const w of p.inalambricos) inalambricos.set(w.id, w)
  }
  return { nodos: [...nodos.values()], cables: [...cables.values()], referencias: [...referencias.values()], inalambricos: [...inalambricos.values()] }
}

/**
 * Disposición en árbol: el núcleo arriba y cada equipo debajo del que lo conecta
 * (switch de distribución → switches de piso → PC y AP), centrado sobre los suyos.
 */
function disposicionArbol(nodos: NodoTopologia[], pares: [number, number][]): Map<number, XYPosition> {
  const porId = new Map(nodos.map((n) => [n.id, n]))
  const vecinos = new Map<number, number[]>()
  for (const [a, b] of pares) {
    vecinos.set(a, [...(vecinos.get(a) ?? []), b])
    vecinos.set(b, [...(vecinos.get(b) ?? []), a])
  }
  const orden = (a: NodoTopologia, b: NodoTopologia) =>
    a.nivel - b.nivel || Number(a.externo) - Number(b.externo) || a.nombre.localeCompare(b.nombre)
  const hijos = new Map<number, number[]>()
  const vistos = new Set<number>()
  const raices: number[] = []
  for (const n of [...nodos].sort(orden)) {
    if (vistos.has(n.id)) continue
    raices.push(n.id)
    vistos.add(n.id)
    const cola = [n.id]
    while (cola.length) {
      const id = cola.shift()!
      const propios = [...new Set(vecinos.get(id) ?? [])]
        .filter((v) => !vistos.has(v) && porId.has(v))
        .sort((a, b) => orden(porId.get(a)!, porId.get(b)!))
      propios.forEach((h) => vistos.add(h))
      hijos.set(id, propios)
      cola.push(...propios)
    }
  }
  const posiciones = new Map<number, XYPosition>()
  let siguiente = 0
  const colocar = (id: number, profundidad: number): number => {
    const suyos = hijos.get(id) ?? []
    let x: number
    if (suyos.length) {
      const xs = suyos.map((h) => colocar(h, profundidad + 1))
      x = (xs[0] + xs[xs.length - 1]) / 2
    } else {
      x = siguiente * PASO.x
      siguiente++
    }
    posiciones.set(id, { x, y: profundidad * PASO.y })
    return x
  }
  for (const r of raices) {
    colocar(r, 0)
    siguiente += 0.5
  }
  return posiciones
}

/**
 * Diagrama lógico general de un piso o de todo el edificio: los equipos sin el plano, en árbol (núcleo arriba)
 * y unidos directamente; los pasivos no se dibujan.
 * Debajo de cada equipo, su IP. La disposición se guarda en este navegador.
 */
function guardarPosicionesDe(clave: string, nodos: { id: string; position: XYPosition }[]) {
  const actuales = { ...leerPosiciones(clave) }
  for (const n of nodos) actuales[Number(n.id.slice(1))] = { x: Math.round(n.position.x), y: Math.round(n.position.y) }
  localStorage.setItem(clavePosiciones(clave), JSON.stringify(actuales))
}

export function DiagramaLogicoGeneral({
  clave,
  pisoIds,
  alAbrirAmbiente,
  alPresionarFondo,
}: {
  /** Identifica la vista para recordar la disposición (p. ej. «piso-17» o «edificio-3»). */
  clave: string
  pisoIds: number[]
  alAbrirAmbiente: (ambienteId: number) => void
  alPresionarFondo: () => void
}) {
  const consultas = useQueries({
    queries: pisoIds.map((id) => ({ queryKey: ['topologia', 'fisico-piso', id], queryFn: () => obtenerDiagramaPiso(id) })),
  })
  const cargando = consultas.some((c) => c.isPending)
  // Cambia solo cuando llega o se refresca algún piso.
  const marca = consultas.map((c) => c.dataUpdatedAt).join(',')
  const [contenido, setContenido] = useState<Contenido | null>(null)
  useEffect(() => {
    if (cargando) return
    setContenido(
      unir(consultas.flatMap((c) => (c.data ? [{ nodos: c.data.nodos, cables: c.data.cables, referencias: c.data.referencias_ap, inalambricos: c.data.inalambricos ?? [] }] : []))),
    )
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cargando, marca])
  const [nodos, setNodos, alCambiarNodos] = useNodesState<NodoEquipo>([])
  // Ctrl+Z / Ctrl+Y: lo deshecho o rehecho también se guarda en el navegador.
  const vistos = useRef<NodoEquipo[]>([])
  vistos.current = nodos
  const arrastre = useDeshacerArrastre(setNodos, () => guardarPosicionesDe(clave, vistos.current))
  const [equipo, setEquipo] = useState<number | null>(null)
  const [probando, setProbando] = useState(false)
  const prueba = usePrueba(probando)
  // P abre y cierra la prueba de conexión; Esc la cierra.
  useEffect(() => {
    const alTeclear = (e: KeyboardEvent) => {
      const foco = e.target as HTMLElement | null
      if (e.ctrlKey || e.metaKey || e.altKey || foco?.closest('input, textarea, select, [role="dialog"], [role="menu"]')) return
      if (e.key === 'Escape') setProbando(false)
      if (e.key.toLowerCase() === 'p') setProbando((v) => !v)
    }
    window.addEventListener('keydown', alTeclear)
    return () => window.removeEventListener('keydown', alTeclear)
  }, [])
  useAtajos('Herramientas', [
    { teclas: 'P', texto: 'Probar conexión: ver si dos equipos se comunican' },
    { teclas: 'Esc', texto: 'Cerrar la prueba de conexión' },
  ])
  const [reordenar, setReordenar] = useState(0)
  const [interfaces, setInterfaces] = useMostrarInterfaces()
  const [colorPor, setColorPor] = useColorPor()
  const [vlan, setVlan] = useState<number | null>(null)

  // Solo conexiones directas entre equipos: los pasivos (patch panel, roseta, ODF) no se dibujan
  // y PC → roseta → patch panel → switch es una sola línea PC → switch; un enlace por par de equipos.
  const directos = useMemo(() => {
    if (!contenido) return []
    const porPar = new Map<string, ReturnType<typeof enlacesDirectos>[number]>()
    for (const e of enlacesDirectos(contenido.nodos, contenido.cables)) {
      const par = [e.origen, e.destino].sort((a, b) => a - b).join('-')
      if (!porPar.has(par)) porPar.set(par, e)
    }
    return [...porPar.values()]
  }, [contenido])

  useEffect(() => {
    if (!contenido) return
    const guardadas = leerPosiciones(clave)
    const visibles = contenido.nodos.filter((n) => !n.tipo.es_pasivo)
    const auto = disposicionArbol(visibles, [
      ...directos.map((e) => [e.origen, e.destino] as [number, number]),
      ...contenido.referencias.map((r) => [r.ap_id, r.switch_id] as [number, number]),
      ...contenido.inalambricos.map((w) => [w.ap_id, w.cliente_id] as [number, number]),
    ])
    setNodos(
      visibles.map((n) => ({
        id: `d${n.id}`,
        type: 'equipo',
        position: guardadas[n.id] ?? auto.get(n.id)!,
        data: {
          nombre: n.nombre,
          icono: n.tipo.icono,
          tipo: n.tipo.nombre,
          estado: n.estado,
          externo: n.externo,
          visible: n.visible,
          ip: n.ip,
          ipOrigen: n.ip_origen,
        },
      })),
    )
  }, [contenido, directos, clave, reordenar, setNodos])

  const aristas = useMemo<AristaCable[]>(() => {
    if (!contenido) return []
    const lista: AristaCable[] = directos.map((e) => {
      // Interfaz de cada equipo: el extremo del primer o último cable de la cadena (los pasivos no cuentan).
      const extremos = [e.cables[0], e.cables[e.cables.length - 1]].flatMap((c) => [c.a, c.b])
      const puerto = (id: number) => (interfaces ? (extremos.find((x) => x.dispositivo_id === id)?.puerto ?? null) : null)
      return {
        id: e.id,
        type: 'cable',
        source: `d${e.origen}`,
        target: `d${e.destino}`,
        selectable: false,
        data: {
          // Sin el color real del cable: es un dato de la topología física.
          ...aspectoCable({ medio: e.medio, vlan: e.cables[0].vlan }, colorPor),
          desplazamiento: 0,
          etiquetaOrigen: puerto(e.origen),
          etiquetaDestino: puerto(e.destino),
          resaltado: false,
        },
      }
    })
    for (const r of contenido.referencias) {
      lista.push({
        id: `r${r.ap_id}`,
        type: 'cable',
        source: `d${r.ap_id}`,
        target: `d${r.switch_id}`,
        selectable: false,
        data: { color: '#94a3b8', punteada: true, desplazamiento: 0, etiquetaOrigen: null, etiquetaDestino: null, resaltado: false },
      })
    }
    return resaltarVlan([...lista, ...aristasWifi(contenido.inalambricos, interfaces)], directos, vlan)
  }, [contenido, directos, interfaces, colorPor, vlan])

  const nodosVistos = useMemo(() => atenuarEquipos(nodos, contenido?.nodos ?? [], directos, vlan, (id) => `d${id}`), [nodos, contenido, directos, vlan])

  if (cargando) return <p className="p-4 text-sm text-muted-foreground">Cargando…</p>
  if (!contenido) return null
  const elegido = contenido.nodos.find((n) => n.id === equipo)

  const guardarPosiciones = () => guardarPosicionesDe(clave, nodos)

  return (
    <ReactFlow<NodoEquipo, AristaCable>
      className={prueba.resultado ? 'modo-probar con-recorrido' : probando ? 'modo-probar' : undefined}
      nodesDraggable={!probando}
      elementsSelectable={!probando}
      nodes={nodosVistos}
      edges={aristas}
      onNodesChange={alCambiarNodos}
      nodeTypes={TIPOS_NODO}
      edgeTypes={TIPOS_ARISTA}
      // Los equipos tienen una sola manija: sin el modo flexible no se dibujan las líneas.
      connectionMode={ConnectionMode.Loose}
      nodesConnectable={false}
      onNodeDragStart={arrastre.onNodeDragStart}
      onNodeDragStop={(e, n, ns) => {
        arrastre.onNodeDragStop(e, n, ns)
        guardarPosiciones()
      }}
      onNodeClick={(_, n) => {
        const id = Number(n.id.slice(1))
        const suyo = contenido.nodos.find((d) => d.id === id)
        if (!probando) setEquipo(id)
        else if (suyo) prueba.elegirEquipo(suyo)
      }}
      onPaneClick={() => {
        setEquipo(null)
        alPresionarFondo()
      }}
      deleteKeyCode={null}
      // Las flechas moverían el equipo elegido sin recordar su lugar.
      disableKeyboardA11y
      fitView
      fitViewOptions={{ padding: 0.15, maxZoom: 1.3 }}
      minZoom={0.05}
      proOptions={{ hideAttribution: true }}
    >
      <Background gap={20} />
      <ExportarDiagrama />
      <Controls showInteractive={false} />
      <AtajosVista ajuste={{ padding: 0.15, maxZoom: 1.3 }} />
      <MiniMap pannable zoomable style={TAMANO_MINIMAPA} />
      <Panel position="center-left">
        <BarraFlotante nombre="Herramientas del diagrama">
          <BotonBarra icono={Radio} nombre="Probar conexión: ver si dos equipos se comunican" tecla="P" activo={probando} onClick={() => setProbando(!probando)} />
        </BarraFlotante>
      </Panel>
      <Panel position="top-left" className="grid justify-items-start gap-2">
        <BotonesDiagrama>
          <ColorCables por={colorPor} alCambiar={setColorPor} enlaces={directos} vlan={vlan} alElegirVlan={setVlan} equipos={contenido.nodos} alElegirEquipo={setEquipo} />
          <BotonInterfaces activo={interfaces} alCambiar={setInterfaces} />
          <BotonOrdenar
            onClick={() => {
              localStorage.removeItem(clavePosiciones(clave))
              setReordenar((n) => n + 1)
            }}
          />
        </BotonesDiagrama>
        {contenido.nodos.length === 0 && <p className="text-xs text-muted-foreground">Sin equipos activos.</p>}
      </Panel>
      {probando && (
        <>
          <RecorridoPing prueba={prueba} />
          <PanelPrueba prueba={prueba} alCerrar={() => setProbando(false)} />
        </>
      )}
      {!probando && elegido && (
        <Panel position="top-right" className="max-h-[calc(100%-2rem)] w-[340px] max-w-[calc(100%-2rem)] overflow-auto rounded-xl border bg-background shadow-lg">
          <PanelEquipo
            equipo={{
              id: elegido.id,
              nombre: elegido.nombre,
              tipo: elegido.tipo.nombre,
              icono: elegido.tipo.icono,
              estado: elegido.estado,
              detalle: elegido.ubicacion?.split(' / ').slice(-2).join(' · '),
              visible: elegido.visible,
            }}
            alCerrar={() => setEquipo(null)}
            alProbar={() => {
              prueba.empezar(elegido)
              setProbando(true)
            }}
          >
            {!elegido.externo && (
              <Button size="sm" variant="outline" onClick={() => alAbrirAmbiente(elegido.ambiente_id)}>
                Abrir su ambiente
              </Button>
            )}
          </PanelEquipo>
        </Panel>
      )}
    </ReactFlow>
  )
}
