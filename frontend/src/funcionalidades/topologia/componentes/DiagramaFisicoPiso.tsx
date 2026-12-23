import { useEffect, useMemo, useRef, useState, type DragEvent } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import {
  Background,
  ConnectionMode,
  Controls,
  MiniMap,
  Panel,
  ReactFlow,
  useNodesState,
  type ReactFlowInstance,
  type XYPosition,
} from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { DialogoTraslado } from '@/funcionalidades/planos/componentes/DialogoTraslado'
import type { Conexion } from '@/funcionalidades/conexiones/tipos'
import { guardarPlano } from '@/funcionalidades/planos/api'
import { fondoVisible, useCambioPlano, useFondo, usePlano } from '@/funcionalidades/planos/hooks'
import type { Plano } from '@/funcionalidades/planos/tipos'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { useUbicarDispositivo } from '@/funcionalidades/dispositivos/hooks'
import { cn } from '@/lib/utils'
import { aspectoEnlace, useColorPor, type ColorPor } from '@/funcionalidades/vlans/colores'
import { ColorCables } from '@/funcionalidades/vlans/componentes/ColorCables'
import { DialogoColorCable, type CableAColorear } from '@/funcionalidades/vlans/componentes/DialogoColorCable'
import { enlacesDirectos, type Enlace } from '../disposicion'
import { useAtajoDeshacer } from '../deshacer'
import { registrarMovimientoPlano, useDiagramaPiso, useMoldearCable, useTrasladar } from '../hooks'
import { TAMANO_MINIMAPA, useCablesPorCanaleta } from '../preferencias'
import { usePrueba } from '../prueba'
import type { DiagramaPiso, NodoTopologia } from '../tipos'
import { BarraHerramientas, leerEquipoArrastrado, llevaEquipo } from './BarraHerramientas'
import { useCableado } from './Cableado'
import { aristasWifi, Cable, Equipo, type AristaCable, type NodoEquipo } from './ElementosDiagrama'
import { Ambiente, CELDA, cuentaMontados, montadosEnRacks, nodoDe, posicionPlano, Rack, type NodoAmbiente, type NodoRack } from './NodosPlano'
import { DialogoQuitarConexion, type ConexionAQuitar } from './DialogoQuitarConexion'
import { DialogoQuitarEquipo, type EquipoAQuitar } from './DialogoQuitarEquipo'
import { atenuarCables, atenuarEquipos, describirEnlace, resaltarVlan, useEtiquetaCable } from './SeguirCable'
import { AyudaModo, BarraModos, clasesModo, LIENZO_MODOS, useModoHerramienta, useNodosDelModo, verDetalles } from './ModosHerramienta'
import { ExportarDiagrama } from '../exportar'
import { DibujoPlano, nodoDibujo, type NodoDibujo } from '@/funcionalidades/planos/componentes/DibujoPlano'
import { Fondo, type NodoFondo } from '@/funcionalidades/planos/componentes/NodosPlano'
import { DuctoPisos } from './DuctoPisos'
import { PanelPrueba } from './PanelPrueba'
import { useAtajos } from '@/hooks/useAtajos'
import { AtajosVista } from './AtajosVista'
import { PanelRack } from './PanelRack'
import { RecorridoPing } from './RecorridoPing'
import { PanelEquipo } from './PanelEquipo'

type NodoPiso = NodoEquipo | NodoAmbiente | NodoRack | NodoFondo | NodoDibujo

const TIPOS_NODO = { equipo: Equipo, ambiente: Ambiente, rack: Rack, fondo: Fondo, dibujo: DibujoPlano }
const TIPOS_ARISTA = { cable: Cable }
const NODO = { ancho: 64, alto: 64 }
const SEPARACION_PARALELAS = 22

interface Opciones {
  conectando: boolean
  ambienteElegido: number | null
  puedeMover: boolean
  fondo: string | null
}

/**
 * El plano del piso con sus equipos donde están ubicados; los montados en un rack, a su lado;
 * los de otros pisos conectados, en un recuadro a la derecha.
 */
function construir(plano: Plano, topo: DiagramaPiso, o: Opciones): NodoPiso[] {
  const nodos: NodoPiso[] = []
  // El plano del piso (imagen con muros y puertas) debajo de todo, donde se ajustó en Sedes y ambientes.
  if (o.fondo && plano.fondo)
    nodos.push({
      id: 'fondo',
      type: 'fondo',
      position: { x: plano.fondo.x, y: plano.fondo.y },
      width: plano.fondo.ancho ?? undefined,
      selectable: false,
      draggable: false,
      focusable: false,
      zIndex: -10,
      className: 'pointer-events-none!',
      data: { url: o.fondo, opacidad: 0.75 },
    })
  if (plano.dibujo) nodos.push(nodoDibujo(plano.dibujo))
  for (const a of plano.ambientes) {
    nodos.push({
      id: `a${a.id}`,
      type: 'ambiente',
      position: { x: a.x, y: a.y },
      width: a.ancho,
      height: a.alto,
      draggable: false,
      selected: a.id === o.ambienteElegido,
      zIndex: -1,
      data: { nombre: a.nombre, detalle: `${a.tipo}${a.codigo ? ` · ${a.codigo}` : ''}`, destino: false, conFondo: !!o.fondo || !!plano.dibujo },
    })
  }

  // Patch panels, rosetas y ODF no se dibujan (los racks sí).
  const activos = topo.nodos.filter((n) => !n.tipo.es_pasivo)
  const porId = new Map(activos.map((n) => [n.id, n]))
  const datosEquipo = (n: NodoTopologia) => ({
    nombre: n.nombre,
    icono: n.tipo.icono,
    tipo: n.tipo.nombre,
    estado: n.estado,
    externo: n.externo,
    visible: n.visible,
    cableando: o.conectando,
  })
  // El rack es un solo ícono con la cantidad de equipos montados; sus equipos no se dibujan aparte.
  const enRack = montadosEnRacks(plano, activos)
  const cuenta = cuentaMontados(enRack)
  const indice = new Map<number, number>()
  const dibujados = new Set<number>(enRack.keys())
  for (const d of plano.dispositivos) {
    const position = posicionPlano(plano, indice, d)
    const parentId = d.en_area_comun ? undefined : `a${d.ambiente_id}`
    if (d.montados_count !== null) {
      nodos.push({
        id: `r${d.id}`,
        type: 'rack',
        parentId,
        position,
        draggable: o.puedeMover && !o.conectando,
        data: { nombre: d.nombre, icono: d.tipo.icono, montados: cuenta.get(d.id) ?? 0 },
      })
      continue
    }
    const n = porId.get(d.id)
    if (!n || dibujados.has(n.id)) continue
    dibujados.add(n.id)
    nodos.push({
      id: `d${n.id}`,
      type: 'equipo',
      parentId,
      position,
      draggable: o.puedeMover && !o.conectando,
      data: datosEquipo(n),
    })
  }

  // Sin lugar en el plano (ni montados en un rack dibujado): en fila arriba de su ambiente.
  const sinLugar = new Map<number, number>()
  for (const n of activos) {
    if (dibujados.has(n.id) || n.externo) continue
    const i = sinLugar.get(n.ambiente_id) ?? 0
    sinLugar.set(n.ambiente_id, i + 1)
    dibujados.add(n.id)
    nodos.push({
      id: `d${n.id}`,
      type: 'equipo',
      parentId: `a${n.ambiente_id}`,
      position: { x: 8 + i * CELDA.ancho, y: 44 },
      draggable: false,
      data: datosEquipo(n),
    })
  }

  // Equipos de otros pisos o ámbitos conectados a este piso: solo el equipo, sin recuadro, a la derecha del plano
  // (al hacer clic se ve su ubicación).
  const derecha = Math.max(0, ...plano.ambientes.map((a) => a.x + a.ancho)) + 80 + 35
  const arriba = Math.min(0, ...plano.ambientes.map((a) => a.y)) + 50
  activos
    .filter((n) => n.externo)
    .forEach((n, i) =>
      nodos.push({
        id: `d${n.id}`,
        type: 'equipo',
        position: { x: derecha, y: arriba + i * NODO.alto },
        draggable: false,
        data: datosEquipo(n),
      }),
    )
  return encimaDeCables(nodos)
}

/** Equipos y racks por encima de los cables: la línea apunta al centro del ícono pero pasa por debajo. */
const encimaDeCables = <T extends { type?: string; zIndex?: number }>(nodos: T[]): T[] =>
  nodos.map((n) => (n.type === 'equipo' || n.type === 'rack' ? { ...n, zIndex: 2 } : n))

function construirAristas(
  d: DiagramaPiso,
  enRack: Map<number, number>,
  canaleta: boolean,
  enlacesPiso: Enlace[],
  colorPor: ColorPor,
  alMoldear?: (enlace: string, puntos: XYPosition[]) => void,
  alColorear?: (enlace: string) => void,
): AristaCable[] {
  const paralelos = new Map<string, number>()
  // Los cables de un equipo montado llegan a su rack; los internos del rack se ven en la vista del rack.
  const enlacesVisibles = enlacesPiso.filter((e) => nodoDe(e.origen, enRack) !== nodoDe(e.destino, enRack))
  const aristas: AristaCable[] = enlacesVisibles.map((e) => {
    const clave = [nodoDe(e.origen, enRack), nodoDe(e.destino, enRack)].sort().join('-')
    const i = paralelos.get(clave) ?? 0
    paralelos.set(clave, i + 1)
    return {
      id: e.id,
      type: 'cable',
      source: nodoDe(e.origen, enRack),
      target: nodoDe(e.destino, enRack),
      // Un cable no seleccionable no recibe clics: para doblarlo tiene que serlo.
      selectable: !!alMoldear,
      zIndex: 1,
      data: {
        ...aspectoEnlace(e, colorPor),
        desplazamiento: i * SEPARACION_PARALELAS,
        etiquetaOrigen: null,
        etiquetaDestino: null,
        resaltado: false,
        ortogonal: canaleta,
        puntos: d.trazos?.[e.id],
        alMoldear,
        alColorear,
      },
    }
  })
  for (const r of d.referencias_ap) {
    aristas.push({
      id: `r${r.ap_id}`,
      type: 'cable',
      source: `d${r.ap_id}`,
      target: `d${r.switch_id}`,
      selectable: false,
      data: { color: '#94a3b8', punteada: true, desplazamiento: 0, etiquetaOrigen: null, etiquetaDestino: null, resaltado: false },
    })
  }
  return [...aristas, ...aristasWifi(d.inalambricos, false, (id) => nodoDe(id, enRack))]
}

interface Traslado {
  id: number
  nombre: string
  ambienteId: number
  destino: string
  plano: XYPosition
}

/**
 * Topología del piso: el mismo plano de Infraestructura (ambientes, área común y equipos en su lugar)
 * con los cables encima. Arrastrar un equipo dentro de su ambiente lo reubica en el plano; a otro ambiente
 * (o traído de la barra) es un traslado con motivo. Con un cable elegido: equipo → puerto → equipo → puerto.
 */
export function DiagramaFisicoPiso({
  edificioId,
  pisoId,
  ambienteElegido,
  alElegirAmbiente,
}: {
  edificioId: number
  pisoId: number
  ambienteElegido: number | null
  alElegirAmbiente: (id: number | null) => void
}) {
  const { data: topo, isPending } = useDiagramaPiso(pisoId)
  const { data: plano, isPending: cargandoPlano } = usePlano(pisoId)
  const imagen = useFondo(plano)
  const fondo = plano ? fondoVisible(plano, imagen) : null
  const tiene = useTienePermiso()
  const trasladar = useTrasladar()
  const ubicar = useUbicarDispositivo()
  const cliente = useQueryClient()
  useAtajoDeshacer()
  const guardar = useCambioPlano(pisoId, (v: { version: number; id: number; x: number; y: number }) =>
    guardarPlano(pisoId, v.version, [], [{ id: v.id, x: v.x, y: v.y }]),
  )
  const [rf, setRf] = useState<ReactFlowInstance<NodoPiso, AristaCable> | null>(null)
  const [nodos, setNodos, alCambiarNodos] = useNodesState<NodoPiso>([])
  const [canaleta, setCanaleta] = useCablesPorCanaleta()
  const [colorPor, setColorPor] = useColorPor()
  const [vlan, setVlan] = useState<number | null>(null)
  const [aColorear, setAColorear] = useState<CableAColorear | null>(null)
  const [equipo, setEquipo] = useState<number | null>(null)
  /** Rack abierto en su vista (frente con sus U), donde se arma. */
  const [rackAbierto, setRackAbierto] = useState<number | null>(null)
  const [destino, setDestino] = useState<string | null>(null)
  const [traslado, setTraslado] = useState<Traslado | null>(null)
  const [errorTraslado, setErrorTraslado] = useState<string | null>(null)
  const contenedor = useRef<HTMLDivElement>(null)
  /** Conectar con otro piso: de dónde sale el cable y, al terminar, la conexión creada. */
  const [ducto, setDucto] = useState<{ equipo: string; puerto: string; hecha: Conexion | null } | null>(null)
  const cableado = useCableado(contenedor, 'fisico', {
    sinGuia: !!ducto || rackAbierto !== null,
    alOtroPiso: () => abrirDucto(),
    alConectar: ducto ? (c) => setDucto({ ...ducto, hecha: c }) : undefined,
    conservarOrigen: !!ducto,
  })
  const { primero } = cableado
  const conOrigen = !!primero
  function abrirDucto() {
    if (primero) setDucto({ equipo: primero.equipo, puerto: primero.puerto, hecha: null })
  }
  // Soltar el cable (Esc, otro cable u otra herramienta) cierra el ducto, salvo que muestre el resultado.
  useEffect(() => {
    if (!conOrigen) setDucto((d) => (d?.hecha ? d : null))
  }, [conOrigen])
  const conectando = !!cableado.cable
  const moldear = useMoldearCable(pisoId)
  const puedeTrasladar = tiene('dispositivos.operar')
  const puedeMover = !!plano?.puede_editar || puedeTrasladar
  // Puntero (ver descripción), mano (mover equipos) o borrar conexión; el servidor revisa además el ámbito (RN-18).
  const puedeBorrar = tiene('conexiones.gestionar')
  const [modo, setModo] = useModoHerramienta(puedeBorrar)
  const probando = modo === 'probar'
  const prueba = usePrueba(probando)
  const [aQuitar, setAQuitar] = useState<ConexionAQuitar | null>(null)
  const [equipoAQuitar, setEquipoAQuitar] = useState<EquipoAQuitar | null>(null)
  // Supr con un equipo elegido: quitarlo (el servidor revisa el permiso en su ambiente).
  const nombreElegido = topo?.nodos.find((n) => n.id === equipo && !n.externo)?.nombre
  useEffect(() => {
    if (equipo === null || !nombreElegido || !puedeTrasladar) return
    const alTeclear = (e: KeyboardEvent) => {
      const foco = e.target as HTMLElement | null
      if (e.key !== 'Delete' || foco?.closest('input, textarea, select, [contenteditable="true"], [role="dialog"]')) return
      setEquipoAQuitar({ id: equipo, nombre: nombreElegido })
    }
    window.addEventListener('keydown', alTeclear)
    return () => window.removeEventListener('keydown', alTeclear)
  }, [equipo, nombreElegido, puedeTrasladar])
  useAtajos('Cambios', [{ teclas: 'Supr', texto: 'Quitar el equipo elegido', activo: puedeTrasladar }])
  // Tomar un cable vuelve al puntero; cambiar a mano o borrar suelta el cable.
  useEffect(() => {
    if (conectando) setModo('seleccionar')
  }, [conectando, setModo])
  const { setCable } = cableado
  useEffect(() => {
    if (modo !== 'seleccionar') setCable(null)
    if (modo === 'probar') setEquipo(null)
  }, [modo, setCable])

  const rehacer = () =>
    plano && topo && setNodos(construir(plano, topo, { conectando, ambienteElegido, puedeMover, fondo }))
  useEffect(() => {
    if (plano && topo) setNodos(construir(plano, topo, { conectando, ambienteElegido, puedeMover, fondo }))
  }, [plano, topo, conectando, ambienteElegido, puedeMover, fondo, setNodos])
  // Resalta el ambiente donde caería el equipo.
  useEffect(() => {
    setNodos((ns) =>
      ns.map((n) =>
        n.type === 'ambiente' && n.data.destino !== (n.id === destino) ? { ...n, data: { ...n.data, destino: n.id === destino } } : n,
      ),
    )
  }, [destino, setNodos])

  // Memorizadas: al arrastrar un equipo hay un render por cuadro y los cables no deben rehacerse en cada uno.
  const borrando = modo === 'borrar'
  const enRack = useMemo(() => (plano && topo ? montadosEnRacks(plano, topo.nodos.filter((n) => !n.tipo.es_pasivo)) : new Map<number, number>()), [plano, topo])
  const enlacesPiso = useMemo(() => (topo ? enlacesDirectos(topo.nodos, topo.cables) : []), [topo])
  const aristas = useMemo(() => {
    if (!topo) return []
    const editable = topo.puede_moldear && !conectando && modo === 'seleccionar'
    const colorear = (id: string) => {
      const e = enlacesPiso.find((x) => x.id === id)
      const nombre = (n: number) => topo.nodos.find((x) => x.id === n)?.nombre ?? '—'
      if (e) setAColorear({ titulo: `${nombre(e.origen)} ↔ ${nombre(e.destino)}`, cables: e.cables })
    }
    return construirAristas(
      topo, enRack, canaleta, enlacesPiso, colorPor, editable ? moldear : undefined, editable && topo.puede_conectar ? colorear : undefined,
    ).map((a) => (borrando ? { ...a, selectable: true } : a))
  }, [topo, enRack, canaleta, enlacesPiso, colorPor, conectando, modo, moldear, borrando])
  const nodosDelModo = useNodosDelModo(nodos, modo)
  const nodosVistos = useMemo(
    () => atenuarEquipos(nodosDelModo, topo?.nodos ?? [], enlacesPiso, vlan, (id) => nodoDe(id, enRack)),
    [nodosDelModo, topo, enlacesPiso, vlan, enRack],
  )
  const aristasVistas = useMemo(
    () => resaltarVlan(atenuarCables(aristas, equipo === null ? null : nodoDe(equipo, enRack)), enlacesPiso, vlan),
    [aristas, equipo, enRack, enlacesPiso, vlan],
  )
  const etiquetaCable = useEtiquetaCable(contenedor, (id) => {
    const e = topo && enlacesPiso.find((x) => x.id === id)
    const color = aristas.find((a) => a.id === id)?.data?.color
    return e && color ? describirEnlace(e, (n) => topo.nodos.find((x) => x.id === n)?.nombre ?? '—', color) : null
  })

  if (isPending || cargandoPlano) return <p className="p-4 text-sm text-muted-foreground">Cargando…</p>
  if (!topo || !plano) return null
  const elegido = topo.nodos.find((n) => n.id === equipo)
  const nombres = new Map(topo.nodos.map((n) => [n.id, n.nombre]))
  function quitar(aristaId: string) {
    const e = enlacesPiso.find((x) => x.id === aristaId)
    if (e) setAQuitar({ titulo: `${nombres.get(e.origen)} ↔ ${nombres.get(e.destino)}`, cables: e.cables.map((c) => c.id) })
  }

  /** Ambiente del plano bajo un punto absoluto; fuera de todos, el área común. */
  function ambienteEn(punto: XYPosition): { id: number; nombre: string; origen: XYPosition } | null {
    const a = plano!.ambientes.find((x) => punto.x >= x.x && punto.x <= x.x + x.ancho && punto.y >= x.y && punto.y <= x.y + x.alto)
    if (a) return { id: a.id, nombre: a.nombre, origen: { x: a.x, y: a.y } }
    return plano!.area_comun_id ? { id: plano!.area_comun_id, nombre: 'Áreas comunes', origen: { x: 0, y: 0 } } : null
  }

  const absoluta = (id: string) => rf?.getInternalNode(id)?.internals.positionAbsolute ?? { x: 0, y: 0 }

  function alSoltar(n: NodoPiso) {
    setDestino(null)
    const id = Number(n.id.slice(1))
    const actual = plano!.dispositivos.find((d) => d.id === id)
    const esquina = absoluta(n.id)
    const sobre = ambienteEn({ x: esquina.x + NODO.ancho / 2, y: esquina.y + NODO.alto / 2 })
    if (!actual || !sobre) return rehacer()
    const relativa = { x: esquina.x - sobre.origen.x, y: esquina.y - sobre.origen.y }
    if (sobre.id === actual.ambiente_id) {
      if (!plano!.puede_editar) {
        toast.info('Reubicar dentro del ambiente requiere permiso para editar el plano.')
        return rehacer()
      }
      guardar.mutate(
        { version: plano!.version, id, x: Math.round(relativa.x), y: Math.round(relativa.y) },
        {
          onSuccess: () => registrarMovimientoPlano(cliente, pisoId, actual, { x: Math.round(relativa.x), y: Math.round(relativa.y) }),
          onError: (e) => {
            toast.error(
              isAxiosError(e) && e.response?.status === 409 ? 'Otro usuario cambió el plano: se cargó lo actual.' : mensajeError(e),
            )
            rehacer()
          },
        },
      )
      return
    }
    if (!puedeTrasladar) {
      toast.info('No tiene permiso para trasladar equipos.')
      return rehacer()
    }
    setTraslado({ id, nombre: actual.nombre, ambienteId: sobre.id, destino: sobre.nombre, plano: relativa })
  }

  function alSoltarDeBarra(e: DragEvent) {
    e.preventDefault()
    setDestino(null)
    const llevado = leerEquipoArrastrado(e)
    if (!llevado || !rf) return
    const punto = rf.screenToFlowPosition({ x: e.clientX, y: e.clientY })
    const sobre = ambienteEn(punto)
    if (!sobre) return
    if (llevado.ambiente_id === null) {
      // Por ubicar: toma este ambiente, su nombre (nomenclatura) y queda «En uso»; sin motivo.
      const plano = { x: punto.x - sobre.origen.x - NODO.ancho / 2, y: punto.y - sobre.origen.y - NODO.alto / 2 }
      ubicar.mutate(
        { id: llevado.id, ambiente_id: sobre.id, plano_x: Math.round(plano.x), plano_y: Math.round(plano.y) },
        {
          onSuccess: (d) => toast.success(`${llevado.nombre} ubicado en ${sobre.nombre} como ${d.nombre}.`),
          onError: (err) => toast.error(mensajeError(err)),
        },
      )
      return
    }
    if (sobre.id === llevado.ambiente_id) {
      toast.info(`${llevado.nombre} ya está en ${sobre.nombre}.`)
      return
    }
    setTraslado({
      id: llevado.id,
      nombre: llevado.nombre,
      ambienteId: sobre.id,
      destino: sobre.nombre,
      plano: { x: punto.x - sobre.origen.x - NODO.ancho / 2, y: punto.y - sobre.origen.y - NODO.alto / 2 },
    })
  }

  return (
    <div className="flex size-full flex-col">
      <div ref={contenedor} className="relative min-h-0 flex-1" onMouseMove={cableado.alMoverRaton}>
        <ReactFlow<NodoPiso, AristaCable>
          // Capas fijas: plano y ambientes (-2, -1), cables (1) e íconos (2). Sin esto React Flow sube los cables
          // de los equipos dentro de un ambiente por encima de ellos.
          zIndexMode="manual"
          className={cn(clasesModo(modo), prueba.resultado && 'con-recorrido')}
          {...LIENZO_MODOS}
          // Solo la mano mueve equipos; un clic muestra los detalles también con ella.
          nodesDraggable={modo === 'mano' && puedeMover}
          elementsSelectable={!probando}
          onEdgeClick={(_, a) => borrando && quitar(a.id)}
          nodes={nodosVistos}
          edges={aristasVistas}
          onEdgeMouseEnter={etiquetaCable.alEntrar}
          onEdgeMouseLeave={etiquetaCable.alSalir}
          onNodesChange={alCambiarNodos}
          onInit={setRf}
          nodeTypes={TIPOS_NODO}
          edgeTypes={TIPOS_ARISTA}
          // Los equipos tienen una sola manija: sin el modo flexible no se dibujan los cables.
          connectionMode={ConnectionMode.Loose}
          nodesConnectable={false}
          onNodeDrag={(_, n) => {
            const p = absoluta(n.id)
            const sobre = ambienteEn({ x: p.x + NODO.ancho / 2, y: p.y + NODO.alto / 2 })
            const actual = plano.dispositivos.find((d) => `${n.type === 'rack' ? 'r' : 'd'}${d.id}` === n.id)
            setDestino(sobre && actual && sobre.id !== actual.ambiente_id && sobre.id !== plano.area_comun_id ? `a${sobre.id}` : null)
          }}
          onNodeDragStop={(_, n) => (n.type === 'equipo' || n.type === 'rack') && alSoltar(n)}
          onDragOver={(e) => {
            if (!llevaEquipo(e) || !rf) return
            e.preventDefault()
            e.dataTransfer.dropEffect = 'move'
            const sobre = ambienteEn(rf.screenToFlowPosition({ x: e.clientX, y: e.clientY }))
            setDestino(sobre && sobre.id !== plano.area_comun_id ? `a${sobre.id}` : null)
          }}
          onDragLeave={() => setDestino(null)}
          onDrop={alSoltarDeBarra}
          onNodeClick={(e, n) => {
            if (probando) {
              const id = Number(n.id.slice(1))
              const suyo = topo.nodos.find((d) => d.id === id)
              if (n.type === 'equipo' && suyo) prueba.elegirEquipo(suyo)
              if (n.type === 'rack') prueba.elegirRack(n.data.nombre as string, topo.nodos.filter((d) => enRack.get(d.id) === id && !d.tipo.es_pasivo))
              return
            }
            if (!verDetalles(modo)) return
            if (n.type === 'equipo') {
              const real = topo.nodos.find((d) => `d${d.id}` === n.id)
              if (real && cableado.clicEnEquipo(real, e)) return
              setEquipo(Number(n.id.slice(1)))
              return
            }
            if (n.type === 'rack') {
              const rackId = Number(n.id.slice(1))
              const montados = topo.nodos.filter((d) => enRack.get(d.id) === rackId)
              // Con un cable en la mano se elige el equipo montado; sin cable se abre la vista del rack.
              if (!cableado.clicEnRack({ nombre: n.data.nombre as string, equipos: montados }, e)) setRackAbierto(rackId)
              return
            }
            setEquipo(null)
            alElegirAmbiente(n.type === 'ambiente' && n.id.startsWith('a') ? Number(n.id.slice(1)) : null)
          }}
          onPaneClick={() => {
            setEquipo(null)
            alElegirAmbiente(null)
          }}
          deleteKeyCode={null}
          fitView
          fitViewOptions={{ padding: { top: '24px', right: '24px', bottom: '24px', left: '68px' }, maxZoom: 1.2 }}
          minZoom={0.05}
          maxZoom={4}
          proOptions={{ hideAttribution: true }}
        >
          <Background gap={20} />
          <ExportarDiagrama />
          <Controls showInteractive={false} />
          <AtajosVista ajuste={{ padding: { top: '24px', right: '24px', bottom: '24px', left: '68px' }, maxZoom: 1.2 }} />
          <MiniMap pannable zoomable style={TAMANO_MINIMAPA} nodeClassName={(n) => (n.type === 'dibujo' ? 'opacity-0' : '')} />
          <Panel position="center-left">
            <BarraModos modo={modo} alCambiar={setModo} puedeBorrar={puedeBorrar} />
          </Panel>
          <Panel position="top-left" className="flex">
            <ColorCables por={colorPor} alCambiar={setColorPor} enlaces={enlacesPiso} vlan={vlan} alElegirVlan={setVlan} equipos={topo.nodos} alElegirEquipo={setEquipo}>
              <Label className="flex items-center gap-2 border-t pt-3 font-normal">
                <Checkbox checked={canaleta} onCheckedChange={(v) => setCanaleta(!!v)} /> Cables por canaleta
              </Label>
            </ColorCables>
          </Panel>
          {probando && (
            <>
              <RecorridoPing prueba={prueba} nodoDe={(id) => nodoDe(id, enRack)} />
              <PanelPrueba prueba={prueba} alCerrar={() => setModo('seleccionar')} />
            </>
          )}
          {!probando && elegido && (
            <Panel
              position="top-right"
              className="max-h-[calc(100%-2rem)] w-[340px] max-w-[calc(100%-2rem)] overflow-auto rounded-xl border bg-background shadow-lg"
            >
              <PanelEquipo
                equipo={{
                  id: elegido.id,
                  nombre: elegido.nombre,
                  tipo: elegido.tipo.nombre,
                  icono: elegido.tipo.icono,
                  estado: elegido.estado,
                  detalle: elegido.ubicacion?.split(' / ').slice(-1)[0],
                  visible: elegido.visible,
                }}
                alCerrar={() => setEquipo(null)}
                alProbar={() => {
                  prueba.empezar(elegido)
                  setModo('probar')
                }}
                alQuitar={elegido.externo ? undefined : () => setEquipoAQuitar({ id: elegido.id, nombre: elegido.nombre })}
              />
            </Panel>
          )}
        </ReactFlow>
        {rackAbierto !== null && (
          <PanelRack
            rackId={rackAbierto}
            puedeArmar={puedeTrasladar}
            cableado={{ ...cableado, alOtroPiso: abrirDucto }}
            colorPor={colorPor}
            alQuitar={puedeBorrar ? setAQuitar : undefined}
            alColorear={puedeBorrar ? setAColorear : undefined}
            alCerrar={() => setRackAbierto(null)}
          />
        )}
        {ducto && (
          <DuctoPisos
            edificioId={edificioId}
            pisoId={pisoId}
            origen={ducto}
            cableado={cableado}
            hecha={ducto.hecha}
            alCerrar={() => setDucto(null)}
          />
        )}
        <AyudaModo
          modo={modo}
          cable={conectando}
          puntero={topo.puede_moldear ? 'Arrastre un punto del cable para doblarlo' : undefined}
          puedeMover={puedeMover}
        />
        {etiquetaCable.capa}
        {cableado.capa}
      </div>
      <BarraHerramientas
        puedeMover={puedeTrasladar}
        puedeConectar={topo.puede_conectar}
        cable={cableado.cable}
        alElegirCable={cableado.setCable}
      />
      {/* El color anotado se ve al colorear por cable. */}
      <DialogoColorCable cable={aColorear} alCerrar={() => setAColorear(null)} alAplicar={() => setColorPor('tipo')} />
      <DialogoQuitarConexion conexion={aQuitar} alCerrar={() => setAQuitar(null)} />
      <DialogoQuitarEquipo equipo={equipoAQuitar} alCerrar={() => setEquipoAQuitar(null)} alQuitado={() => setEquipo(null)} />
      <DialogoTraslado
        traslado={traslado && { nodoId: `d${traslado.id}`, dispositivo: traslado.nombre, destino: traslado.destino }}
        guardando={trasladar.isPending}
        error={errorTraslado}
        alCancelar={() => {
          setTraslado(null)
          setErrorTraslado(null)
          rehacer()
        }}
        alConfirmar={(motivo) =>
          traslado &&
          trasladar.mutate(
            { id: traslado.id, ambienteId: traslado.ambienteId, motivo, plano: traslado.plano },
            {
              onSuccess: () => {
                toast.success(`${traslado.nombre} trasladado a ${traslado.destino}.`)
                setTraslado(null)
                setErrorTraslado(null)
              },
              onError: (e) => setErrorTraslado(mensajeError(e)),
            },
          )
        }
      />
    </div>
  )
}
