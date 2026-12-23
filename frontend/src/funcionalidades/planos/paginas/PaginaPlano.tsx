import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { useEffect, useMemo, useRef, useState } from 'react'
import { Background, Controls, Panel, ReactFlow, useNodesState, type ReactFlowInstance, type XYPosition } from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { ArrowLeft, Copy, Download, ImageMinus, ImagePlus, Move, Network, PencilRuler, Plus, Redo2, Save, Undo2, WandSparkles } from 'lucide-react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { PaginaNoEncontrada, PaginaSinAcceso } from '@/componentes/comunes/PaginasEstado'
import { MarcoPanel, Pista, Placa, Seccion, VolverPanel } from '@/componentes/comunes/PanelLateral'
import { sigla, siglaPiso } from '@/lib/siglas'
import { contar } from '@/lib/textos'
import { EnlaceFicha } from '@/funcionalidades/dispositivos/componentes/EnlaceFicha'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { cambiarUbicacion } from '@/funcionalidades/dispositivos/api'
import { EtiquetaEstado } from '@/funcionalidades/dispositivos/componentes/EtiquetaEstado'
import { DialogoLugar } from '@/funcionalidades/infraestructura/componentes/DialogoLugar'
import { leerErrores, mensajeError } from '@/funcionalidades/seguridad/errores'
import { guardarDibujo, guardarPlano, obtenerPlano, quitarFondo, subirFondo } from '../api'
import { CapaDibujo } from '../componentes/CapaDibujo'
import { DibujoPlano, nodoDibujo, type NodoDibujo } from '../componentes/DibujoPlano'
import { AvisoDibujo } from '../componentes/AvisoDibujo'
import { DialogoCopiarPlano } from '../componentes/DialogoCopiarPlano'
import { DialogoGenerar } from '../componentes/DialogoGenerar'
import { DialogoTraslado, type Traslado } from '../componentes/DialogoTraslado'
import { Ambiente, Dispositivo, Fondo, type NodoAmbiente, type NodoDispositivo, type NodoFondo } from '../componentes/NodosPlano'
import { EncuadrarImagen } from '../componentes/EncuadrarImagen'
import { BarraDibujo, PanelDibujo, PiezasDibujo } from '../componentes/PanelDibujo'
import { ContextoPlano } from '../contexto'
import type { Dibujo } from '../dibujo'
import { useEditorDibujo } from '../editorDibujo'
import { pisoGuardado, planosDelEdificio } from '../edificio'
import { generarPlanos } from '../generar'
import type { OpcionesPlano } from '../componentes/OpcionesGenerar'
import { clavePlano, fondoVisible, useCambioPlano, useFondo, usePlano } from '../hooks'
import { posicionInicial } from '../grilla'
import { useAtajos } from '@/hooks/useAtajos'
import { AtajosVista } from '@/funcionalidades/topologia/componentes/AtajosVista'
import { useDeshacerArrastre } from '@/funcionalidades/topologia/deshacer'
import { descargar, exportarActual, ExportarDiagrama } from '@/funcionalidades/topologia/exportar'
import type { CapaPlano, Plano } from '../tipos'

type NodoPlano = NodoAmbiente | NodoFondo | NodoDibujo | NodoDispositivo

const TIPOS_NODO = { ambiente: Ambiente, fondo: Fondo, dibujo: DibujoPlano, dispositivo: Dispositivo }
const MAXIMO_FONDO = 10 * 1024 * 1024
/** Por debajo de este zoom se ve el conteo por ambiente en lugar de los equipos. */
const ZOOM_CONTEO = 0.45
const TODAS: Record<CapaPlano, boolean> = { red: true, equipos: true, puntos: true, racks: true }

interface Vista {
  enfoque: number | null
  capas: Record<CapaPlano, boolean>
  alejado: boolean
  /** Modo «Ajustar fondo»: solo la imagen se mueve y cambia de tamaño. */
  ajustarFondo: boolean
  /** El editor muestra el dibujo encima; ambientes y equipos quedan quietos, como guía. */
  dibujando: boolean
}

/** Posición y ancho del fondo tal como quedó en pantalla. */
function fondoDe(nodos: NodoPlano[]) {
  const f = nodos.find((n) => n.type === 'fondo')
  const ancho = f && (f.width ?? f.measured?.width)
  return f && ancho ? { x: Math.round(f.position.x), y: Math.round(f.position.y), ancho: Math.max(100, Math.round(ancho)) } : undefined
}

/** Contenedores y equipos; si hay cambios sin guardar, conserva lo que el usuario movió. */
function construirNodos(plano: Plano, fondo: string | null, vista: Vista, previos: NodoPlano[]): NodoPlano[] {
  const anteriores = new Map(previos.map((n) => [n.id, n]))
  const nodos: NodoPlano[] = []
  if (fondo && plano.fondo) {
    const previo = anteriores.get('fondo')
    nodos.push({
      id: 'fondo',
      type: 'fondo',
      position: previo?.position ?? { x: plano.fondo.x, y: plano.fondo.y },
      width: previo?.width ?? plano.fondo.ancho ?? undefined,
      // Oculta y no ausente: así no se pierde un ajuste sin guardar.
      hidden: !vista.ajustarFondo && !vista.dibujando && !fondoVisible(plano, fondo),
      draggable: vista.ajustarFondo,
      selectable: vista.ajustarFondo,
      selected: vista.ajustarFondo,
      focusable: false,
      // Debajo de todo: ambientes, equipos y cables. Fuera del ajuste no recibe el puntero (se arrastra el lienzo).
      zIndex: -10,
      className: vista.ajustarFondo ? undefined : 'pointer-events-none!',
      data: { url: fondo, ajustable: vista.ajustarFondo },
    })
  }
  if (plano.dibujo && !vista.dibujando) nodos.push(nodoDibujo(plano.dibujo))
  const conteos = new Map(plano.ambientes.map((a) => [a.id, a.dispositivos_count]))
  for (const a of plano.ambientes) {
    const previo = anteriores.get(`a${a.id}`)
    nodos.push({
      id: `a${a.id}`,
      type: 'ambiente',
      position: previo?.position ?? { x: a.x, y: a.y },
      width: previo?.width ?? a.ancho,
      height: previo?.height ?? a.alto,
      draggable: plano.puede_editar && !vista.ajustarFondo && !vista.dibujando,
      // Al ajustar el fondo, los ambientes dejan pasar el puntero hacia la imagen.
      className: vista.ajustarFondo ? 'pointer-events-none!' : undefined,
      data: {
        nombre: a.nombre,
        codigo: a.codigo,
        tipo: a.tipo,
        editable: plano.puede_editar,
        enfocado: a.id === vista.enfoque,
        conteo: conteos.get(a.id) ?? 0,
        alejado: vista.alejado,
        conFondo: !!fondo || !!plano.dibujo || vista.dibujando,
        guia: vista.dibujando,
      },
    })
  }
  const indice = new Map<number, number>()
  for (const d of plano.dispositivos) {
    const previo = anteriores.get(`d${d.id}`)
    const mismoLugar = previo?.type === 'dispositivo' && previo.data.ambienteId === d.ambiente_id
    nodos.push({
      id: `d${d.id}`,
      type: 'dispositivo',
      parentId: d.en_area_comun ? undefined : `a${d.ambiente_id}`,
      position: mismoLugar
        ? previo.position
        : d.x !== null && d.y !== null
          ? { x: d.x, y: d.y }
          : posicionInicial(plano, indice, d.ambiente_id, d.en_area_comun),
      // Los equipos se manipulan encima del fondo también mientras se ajusta la imagen.
      draggable: plano.puede_editar && !vista.dibujando,
      className: vista.dibujando ? 'opacity-40' : undefined,
      hidden: vista.alejado || !vista.capas[d.capa],
      zIndex: 1,
      data: {
        nombre: d.nombre,
        codigo: d.codigo_interno,
        icono: d.tipo.icono,
        tipo: d.tipo.nombre,
        estado: d.estado,
        capa: d.capa,
        ambienteId: d.ambiente_id,
        montados: d.montados_count,
      },
    })
  }
  return nodos
}

/** Ambientes y equipos donde los pone el plano generado. */
function conPosiciones(nodos: NodoPlano[], posiciones: Dibujo['posiciones']): NodoPlano[] {
  if (!posiciones) return nodos
  const lugares = new Map<string, { x: number; y: number; ancho?: number; alto?: number }>([
    ...posiciones.ambientes.map((a) => [`a${a.id}`, a] as const),
    ...posiciones.dispositivos.map((d) => [`d${d.id}`, d] as const),
  ])
  return nodos.map((n) => {
    const l = lugares.get(n.id)
    if (!l) return n
    return { ...n, position: { x: l.x, y: l.y }, ...(l.ancho && { width: l.ancho, height: l.alto }) } as NodoPlano
  })
}

/** Plano esquemático del piso con sus equipos (RF-07, RF-34, RF-35, RF-36). */
export default function PaginaPlano() {
  const pisoId = Number(useParams().id)
  const [parametros] = useSearchParams()
  const enfoque = Number(parametros.get('ambiente')) || null
  const { data: plano, error, isPending } = usePlano(pisoId)
  const fondo = useFondo(plano)
  const cliente = useQueryClient()
  const [nodos, setNodos, alCambiarNodos] = useNodesState<NodoPlano>([])
  const [sucio, setSucio] = useState(false)
  const arrastre = useDeshacerArrastre(setNodos, () => setSucio(true))
  const [copiar, setCopiar] = useState(false)
  const [nuevoAmbiente, setNuevoAmbiente] = useState(false)
  const [capas, setCapas] = useState(TODAS)
  const [alejado, setAlejado] = useState(false)
  const [ajustarFondo, setAjustarFondo] = useState(false)
  const editor = useEditorDibujo()
  const dibujando = editor.activo
  const posiciones = dibujando ? editor.dibujo.posiciones : undefined
  const nodosVista = useMemo(() => conPosiciones(nodos, posiciones), [nodos, posiciones])
  const [generar, setGenerar] = useState(false)
  const [generando, setGenerando] = useState(false)
  /** Otro usuario guardó el dibujo mientras se dibujaba: se elige cuál queda. */
  const [conflicto, setConflicto] = useState<Plano | null>(null)
  const [seleccionado, setSeleccionado] = useState<number | null>(null)
  const [traslado, setTraslado] = useState<(Traslado & { ambienteId: number; posicion: XYPosition; parentId?: string }) | null>(null)
  const instancia = useRef<ReactFlowInstance<NodoPlano> | null>(null)
  const origenArrastre = useRef<{ position: XYPosition; parentId?: string } | null>(null)
  const entrada = useRef<HTMLInputElement>(null)
  const sucioRef = useRef(sucio)
  sucioRef.current = sucio
  const contexto = useMemo(() => ({ alCambiar: () => setSucio(true) }), [])

  const guardar = useCambioPlano(pisoId, (v: { version: number; nodos: NodoPlano[] }) =>
    guardarPlano(
      pisoId,
      v.version,
      v.nodos
        .filter((n): n is NodoAmbiente => n.type === 'ambiente')
        .map((n) => ({
          id: Number(n.id.slice(1)),
          x: Math.round(n.position.x),
          y: Math.round(n.position.y),
          ancho: Math.round(n.width ?? n.measured?.width ?? 260),
          alto: Math.round(n.height ?? n.measured?.height ?? 180),
        })),
      v.nodos
        .filter((n): n is NodoDispositivo => n.type === 'dispositivo')
        .map((n) => ({ id: Number(n.id.slice(1)), x: Math.round(n.position.x), y: Math.round(n.position.y) })),
      fondoDe(v.nodos),
    ),
  )
  const dibujar = useCambioPlano(pisoId, (v: { version: number; dibujo: Dibujo }) => guardarDibujo(pisoId, v.version, v.dibujo))
  const fondoNuevo = useCambioPlano(pisoId, (v: { imagen: Blob; nombre: string }) => subirFondo(pisoId, v.imagen, v.nombre))
  const sinFondo = useCambioPlano(pisoId, () => quitarFondo(pisoId))
  const trasladar = useMutation({
    mutationFn: (v: { id: number; ambienteId: number; motivo: string; posicion: XYPosition }) =>
      cambiarUbicacion(v.id, {
        ambiente_id: v.ambienteId,
        motivo: v.motivo,
        rack_id: null,
        posicion_rack_u: null,
        unidades_rack: null,
        plano_x: Math.round(v.posicion.x),
        plano_y: Math.round(v.posicion.y),
      }),
  })

  // Solo las capas con algo que mostrar: lo montado en un rack (patch panels, ODF) se ve como el rack.
  const capasConEquipos = plano ? (Object.keys(plano.capas) as CapaPlano[]).filter((c) => plano.dispositivos.some((d) => d.capa === c)) : []

  useEffect(() => {
    if (plano) setNodos((previos) => construirNodos(plano, fondo, { enfoque, capas, alejado, ajustarFondo, dibujando }, sucioRef.current ? previos : []))
  }, [plano, fondo, enfoque, capas, alejado, ajustarFondo, dibujando, setNodos])

  // Las esquinas de los ambientes, donde están ahora en pantalla: los muros se alinean con ellas.
  const guias = useMemo(
    () =>
      nodosVista.flatMap((n) =>
        n.type === 'ambiente'
          ? [n.position, { x: n.position.x + (n.width ?? 0), y: n.position.y + (n.height ?? 0) }].map((p) => ({ x: Math.round(p.x), y: Math.round(p.y) }))
          : [],
      ),
    [nodosVista],
  )

  const vistaInicial = useMemo(
    () => (enfoque ? { nodes: [{ id: `a${enfoque}` }], maxZoom: 1.5, padding: 0.4 } : { padding: 0.1 }),
    [enfoque],
  )
  const elegido = plano?.dispositivos.find((d) => d.id === seleccionado)

  /** Con un margen para los muros exteriores y, a la izquierda, para la barra de modos. */
  function encuadrar() {
    void instancia.current?.fitView({ padding: { top: '40px', right: '40px', bottom: '40px', left: '72px' }, maxZoom: 1.2, duration: 200 })
  }

  // El panel de piezas cambia el ancho del dibujo: se encuadra cuando ya está o ya no está.
  const antes = useRef(dibujando)
  useEffect(() => {
    if (antes.current === dibujando) return
    antes.current = dibujando
    const t = setTimeout(encuadrar, 80)
    return () => clearTimeout(t)
  }, [dibujando])

  useAtajos('Cambios', [
    {
      teclas: 'Ctrl+S',
      texto: 'Guardar cambios',
      activo: !!plano?.puede_editar,
      enCampos: true,
      accion: () => {
        if (guardar.isPending || dibujar.isPending) return
        if (dibujando && editor.conCambios) alGuardarDibujo(editor.version!)
        else if (!dibujando && sucio) alGuardar()
        else toast.info('No hay cambios por guardar.', { id: 'guardar' })
      },
    },
  ])

  if (isAxiosError(error) && error.response?.status === 403) return <PaginaSinAcceso />
  if (isAxiosError(error) && error.response?.status === 404) return <PaginaNoEncontrada />

  function alGuardar() {
    guardar.mutate(
      { version: plano!.version, nodos },
      {
        onSuccess: () => {
          setSucio(false)
          toast.success('Disposición guardada.')
        },
        onError: (e) => {
          toast.error(mensajeError(e))
          // RN-34: otro usuario guardó antes; se descarta lo propio y se carga la versión actual.
          if (isAxiosError(e) && e.response?.status === 409) {
            setSucio(false)
            void cliente.invalidateQueries({ queryKey: clavePlano(pisoId) })
          }
        },
      },
    )
  }

  function empezarDibujo() {
    setAjustarFondo(false)
    setSeleccionado(null)
    editor.empezar(plano!.dibujo, plano!.dibujo_version)
  }

  async function alGenerar(o: OpcionesPlano) {
    // Los demás pisos dan el tamaño del edificio y el lugar de la escalera.
    setGenerando(true)
    let otros: Plano[]
    try {
      otros = (await planosDelEdificio(plano!.piso.edificio.id)).filter((p) => p.piso.id !== pisoId)
    } catch (e) {
      return void toast.error(mensajeError(e))
    } finally {
      setGenerando(false)
    }
    const ambientes = nodos
      .filter((n): n is NodoAmbiente => n.type === 'ambiente')
      .map((n) => ({ id: Number(n.id.slice(1)), x: Math.round(n.position.x), y: Math.round(n.position.y), ancho: Math.round(n.width ?? 260), alto: Math.round(n.height ?? 180) }))
    const comunes = nodos
      .filter((n) => n.type === 'dispositivo' && !n.parentId)
      .map((n) => ({ id: Number(n.id.slice(1)), x: n.position.x, y: n.position.y }))
    const pisos = [{ ...pisoGuardado(plano!, true, o.acomodar), ambientes, comunes }, ...otros.map((p) => pisoGuardado(p, false))]
    const { dibujo, sinEscalera } = generarPlanos(pisos, o.escalera).get(pisoId)!
    setGenerar(false)
    empezarDibujo()
    // Como un cambio más del borrador: Ctrl+Z vuelve a lo que había.
    editor.cambiar(() => dibujo)
    editor.usar('elegir')
    setTimeout(encuadrar, 100)
    if (sinEscalera) toast.info('No hay lugar libre para la escalera: agréguela donde corresponda.')
  }

  function alGuardarDibujo(version: number) {
    dibujar.mutate(
      { version, dibujo: editor.dibujo },
      {
        onSuccess: () => {
          // Lo que el plano generado movió ya está guardado: también en pantalla si había cambios sin guardar.
          setNodos((ns) => conPosiciones(ns, posiciones))
          setConflicto(null)
          editor.terminar()
          toast.success('Plano guardado.')
        },
        onError: async (e) => {
          if (!isAxiosError(e) || e.response?.status !== 409) return void toast.error(mensajeError(e))
          // El dibujo propio no se pierde: se pregunta cuál queda.
          try {
            setConflicto(await obtenerPlano(pisoId))
          } catch (otro) {
            toast.error(mensajeError(otro))
          }
        },
      },
    )
  }

  /** El plano con lo que se ve ahora: los equipos de las capas activas, donde están en pantalla. */
  async function exportarSvg() {
    const { planoComoSvg } = await import('../exportarSvg')
    const lugares = new Map(nodos.map((n) => [n.id, n.position]))
    const url = URL.createObjectURL(
      planoComoSvg({
        titulo: `${plano!.piso.edificio.nombre} · ${plano!.piso.nombre}`,
        dibujo: plano!.dibujo!,
        ambientes: nodos.filter((n): n is NodoAmbiente => n.type === 'ambiente').map((n) => ({ ...n.position, nombre: n.data.nombre })),
        equipos: nodos
          .filter((n): n is NodoDispositivo => n.type === 'dispositivo' && capas[n.data.capa])
          .map((n) => {
            const base = (n.parentId && lugares.get(n.parentId)) || { x: 0, y: 0 }
            return { x: base.x + n.position.x, y: base.y + n.position.y, nombre: n.data.nombre, icono: n.data.icono }
          }),
      }),
    )
    descargar(url, `plano-${plano!.piso.nombre.replace(/[\\/:*?"<>|]+/g, '-')}.svg`)
    setTimeout(() => URL.revokeObjectURL(url), 10_000)
  }

  /**
   * Soltar un equipo: dentro de su ambiente solo cambia la posición (se deshace con Ctrl+Z); en otro, pide el motivo
   * del traslado. Devuelve si fue un movimiento en pantalla.
   */
  function alSoltar(nodo: NodoPlano): boolean {
    if (nodo.type !== 'dispositivo' || !plano || !instancia.current) {
      setSucio(true)
      return true
    }
    const rf = instancia.current
    const absoluta = rf.getInternalNode(nodo.id)?.internals.positionAbsolute ?? nodo.position
    const centro = { x: absoluta.x + (nodo.measured?.width ?? 64) / 2, y: absoluta.y + 20 }
    const contenedor = rf
      .getNodes()
      .filter((n): n is NodoAmbiente => n.type === 'ambiente')
      .find((a) => {
        const ancho = a.width ?? a.measured?.width ?? 0
        const alto = a.height ?? a.measured?.height ?? 0
        return centro.x >= a.position.x && centro.x <= a.position.x + ancho && centro.y >= a.position.y && centro.y <= a.position.y + alto
      })
    const destinoId = contenedor ? Number(contenedor.id.slice(1)) : plano.area_comun_id
    if (!destinoId || destinoId === nodo.data.ambienteId) {
      setSucio(true)
      return true
    }
    setTraslado({
      nodoId: nodo.id,
      dispositivo: nodo.data.nombre,
      destino: contenedor ? contenedor.data.nombre : 'Áreas comunes',
      ambienteId: destinoId,
      posicion: contenedor ? { x: absoluta.x - contenedor.position.x, y: absoluta.y - contenedor.position.y } : absoluta,
      parentId: contenedor?.id,
    })
    return false
  }

  function cancelarTraslado() {
    const origen = origenArrastre.current
    if (traslado && origen) {
      setNodos((ns) =>
        ns.map((n) => (n.id === traslado.nodoId ? ({ ...n, position: origen.position, parentId: origen.parentId } as NodoPlano) : n)),
      )
    }
    trasladar.reset()
    setTraslado(null)
  }

  function confirmarTraslado(motivo: string) {
    if (!traslado) return
    trasladar.mutate(
      { id: Number(traslado.nodoId.slice(1)), ambienteId: traslado.ambienteId, motivo, posicion: traslado.posicion },
      {
        onSuccess: () => {
          toast.success(`${traslado.dispositivo} ahora está en «${traslado.destino}».`)
          setTraslado(null)
          trasladar.reset()
          void cliente.invalidateQueries({ queryKey: ['dispositivos'] })
          // La nueva ubicación y posición ya están guardadas: se recarga el plano.
          setNodos((ns) => ns.filter((n) => n.id !== traslado.nodoId))
          void cliente.invalidateQueries({ queryKey: clavePlano(pisoId) })
        },
      },
    )
  }

  async function elegirFondo(archivos: FileList | null) {
    const archivo = archivos?.[0]
    if (entrada.current) entrada.current.value = ''
    if (!archivo) return
    if (archivo.size > MAXIMO_FONDO) {
      toast.error('El archivo no puede pasar de 10 MB.')
      return
    }
    try {
      const esPdf = archivo.type === 'application/pdf' || archivo.name.toLowerCase().endsWith('.pdf')
      const imagen = esPdf ? await (await import('../pdf')).primeraPaginaComoPng(archivo) : archivo
      fondoNuevo.mutate(
        { imagen, nombre: esPdf ? 'plano.png' : archivo.name },
        { onSuccess: () => toast.success('Fondo actualizado.'), onError: (e) => toast.error(mensajeError(e)) },
      )
    } catch {
      toast.error('No se pudo leer el PDF.')
    }
  }

  const errorTraslado = trasladar.error
    ? (leerErrores(trasladar.error).general ?? Object.values(leerErrores(trasladar.error).campos)[0])
    : null

  const nombreArchivo = `plano-${plano?.piso.nombre ?? 'piso'}`

  const panelPiso = plano && (
    <>
      <Placa
        sigla={siglaPiso(plano.piso.nivel)}
        tipo={dibujando ? 'Editar plano' : 'Plano'}
        nombre={plano.piso.nombre}
        detalle={`${plano.piso.edificio.nombre} · Nivel ${plano.piso.nivel}`}
      />
      {dibujando ? (
        <PanelDibujo editor={editor} tieneFondo={plano.tiene_fondo} />
      ) : (
        <>
          {plano.puede_editar && (
            <>
              <Seccion titulo="Plano">
                {/* El plano se genera; editarlo es solo para corregir lo generado. */}
                <div className="flex gap-2 *:flex-1">
                  <Button
                    variant={plano.dibujo ? 'outline' : 'default'}
                    disabled={plano.ambientes.length === 0}
                    title={plano.ambientes.length === 0 ? 'Registre primero los ambientes del piso' : undefined}
                    onClick={() => setGenerar(true)}
                  >
                    <WandSparkles /> Generar plano
                  </Button>
                  {plano.dibujo && (
                    <Button variant="outline" onClick={empezarDibujo}>
                      <PencilRuler /> Editar plano
                    </Button>
                  )}
                </div>
              </Seccion>
              <Seccion titulo="Ambientes" cuenta={plano.ambientes.length}>
                <div className="flex gap-2 *:flex-1">
                  <Button variant="outline" onClick={() => setNuevoAmbiente(true)}>
                    <Plus /> Registrar
                  </Button>
                  <Button variant="outline" title="Copiar la posición de los ambientes de otro piso" onClick={() => setCopiar(true)}>
                    <Copy /> Copiar de otro piso
                  </Button>
                </div>
              </Seccion>
              <Seccion titulo="Imagen de fondo">
                <input ref={entrada} type="file" accept=".png,.jpg,.jpeg,.pdf" className="hidden" onChange={(e) => void elegirFondo(e.target.files)} />
                <div className="grid grid-cols-2 gap-2">
                  <Button
                    variant="outline"
                    className={plano.tiene_fondo ? undefined : 'col-span-2'}
                    disabled={fondoNuevo.isPending}
                    onClick={() => entrada.current?.click()}
                  >
                    <ImagePlus /> {fondoNuevo.isPending ? 'Subiendo…' : plano.tiene_fondo ? 'Cambiar' : 'Subir imagen o PDF'}
                  </Button>
                  {plano.tiene_fondo && (
                    <>
                      <Confirmacion
                        disparador={<Button variant="outline" className="text-destructive" disabled={sinFondo.isPending} />}
                        titulo="Quitar fondo"
                        descripcion="Se elimina la imagen del piso. Los ambientes y los equipos no cambian."
                        confirmar="Quitar"
                        peligroso
                        alConfirmar={() => sinFondo.mutate(undefined, { onError: (e) => toast.error(mensajeError(e)) })}
                      >
                        <ImageMinus /> Quitar
                      </Confirmacion>
                      <Button
                        className="col-span-2"
                        variant={ajustarFondo ? 'default' : 'outline'}
                        aria-pressed={ajustarFondo}
                        title="Mover y cambiar el tamaño de la imagen para que calce con los ambientes"
                        onClick={() => setAjustarFondo((v) => !v)}
                      >
                        <Move /> {ajustarFondo ? 'Terminar ajuste' : 'Ajustar posición y tamaño'}
                      </Button>
                    </>
                  )}
                </div>
              </Seccion>
            </>
          )}
          {capasConEquipos.length > 0 && (
            <Seccion titulo="Capas">
              <div>
                {capasConEquipos.map((c) => (
                  <Label key={c} className="flex items-center gap-2 py-1 font-normal">
                    <Checkbox checked={capas[c]} onCheckedChange={(v) => setCapas((x) => ({ ...x, [c]: !!v }))} />
                    {plano.capas[c]}
                  </Label>
                ))}
              </div>
            </Seccion>
          )}
          <Pista>
            {plano.puede_editar
              ? 'Arrastre los ambientes y equipos para moverlos y presione «Guardar cambios». Clic en un equipo: sus datos.'
              : 'Clic en un equipo: sus datos.'}
          </Pista>
        </>
      )}
    </>
  )

  const panelEquipo = plano && elegido && (
    <>
      <VolverPanel texto="Volver al plano" onClick={() => setSeleccionado(null)} />
      <Placa
        sigla={sigla(elegido.tipo.nombre)}
        tipo={elegido.tipo.nombre}
        nombre={elegido.nombre}
        detalle={elegido.codigo_interno}
      />
      <div className="flex items-center gap-2 text-sm">
        <EtiquetaEstado estado={elegido.estado} />
        {elegido.montados_count !== null && contar(elegido.montados_count, 'equipo montado', 'equipos montados')}
      </div>
      <div className="flex gap-2 *:flex-1">
        <Button nativeButton={false} render={<EnlaceFicha id={elegido.id} />}>
          Detalles
        </Button>
        <Button
          variant="outline"
          nativeButton={false}
          render={<Link to={`/topologia-fisica/${plano.piso.edificio.id}?piso=${plano.piso.id}`} />}
        >
          <Network /> Topología
        </Button>
      </div>
    </>
  )

  const barra = (
    <>
      <h2 className="sr-only">{plano ? `Plano · ${plano.piso.nombre}` : 'Plano'}</h2>
      <Button size="sm" variant="outline" nativeButton={false} render={<Link to={`/infraestructura/piso/${pisoId}`} />}>
        <ArrowLeft /> Volver al piso
      </Button>
      <div className="ml-auto flex flex-wrap gap-2">
        {dibujando ? (
          <>
            <Button variant="outline" size="icon-sm" aria-label="Deshacer" title="Deshacer (Ctrl+Z)" disabled={!editor.hayPasado} onClick={editor.deshacer}>
              <Undo2 />
            </Button>
            <Button variant="outline" size="icon-sm" aria-label="Rehacer" title="Rehacer (Ctrl+Y)" disabled={!editor.hayFuturo} onClick={editor.rehacer}>
              <Redo2 />
            </Button>
            {editor.conCambios ? (
              <Confirmacion
                disparador={<Button size="sm" variant="outline" disabled={dibujar.isPending} />}
                titulo="Descartar los cambios"
                descripcion="El plano queda como estaba antes de generarlo o editarlo."
                confirmar="Descartar"
                peligroso
                alConfirmar={editor.terminar}
              >
                Cancelar
              </Confirmacion>
            ) : (
              <Button size="sm" variant="outline" onClick={editor.terminar}>
                Cancelar
              </Button>
            )}
            <Button size="sm" disabled={!editor.conCambios || dibujar.isPending} onClick={() => alGuardarDibujo(editor.version!)}>
              <Save /> {dibujar.isPending ? 'Guardando…' : 'Guardar plano'}
            </Button>
          </>
        ) : (
          plano && (
            <>
              {plano.dibujo && (
                <Button
                  size="sm"
                  variant="outline"
                  title="Descargar el plano en líneas, para ampliarlo o editarlo en otro programa"
                  onClick={() => void exportarSvg()}
                >
                  <Download /> Exportar SVG
                </Button>
              )}
              <Button size="sm" variant="outline" title="Descargar el plano como imagen" onClick={() => void exportarActual(nombreArchivo)}>
                <Download /> Exportar PNG
              </Button>
              {plano.puede_editar && sucio && (
                <Button size="sm" disabled={guardar.isPending} onClick={alGuardar}>
                  <Save /> {guardar.isPending ? 'Guardando…' : 'Guardar cambios'}
                </Button>
              )}
            </>
          )
        )}
      </div>
    </>
  )

  return (
    <>
      <MarcoPanel
        barra={barra}
        izquierda={dibujando && <PiezasDibujo editor={editor} />}
        panel={<div className="grid gap-4">{(!dibujando && panelEquipo) || panelPiso}</div>}
      >
        {isPending ? (
          <p className="p-4 text-sm text-muted-foreground">Cargando…</p>
        ) : (
          plano && (
            <ContextoPlano.Provider value={contexto}>
              <ReactFlow<NodoPlano>
                nodes={nodosVista}
                onNodesChange={alCambiarNodos}
                nodeTypes={TIPOS_NODO}
                onInit={(rf) => (instancia.current = rf)}
                onNodeDragStart={(e, n, ns) => {
                  origenArrastre.current = { position: n.position, parentId: n.parentId }
                  arrastre.onNodeDragStart(e, n, ns)
                }}
                onNodeDragStop={(e, n, ns) => {
                  if (alSoltar(n)) arrastre.onNodeDragStop(e, n, ns)
                }}
                onSelectionDragStop={() => setSucio(true)}
                onNodeClick={(_, n) => setSeleccionado(n.type === 'dispositivo' ? Number(n.id.slice(1)) : null)}
                onPaneClick={() => setSeleccionado(null)}
                onMoveEnd={(_, v) => setAlejado(v.zoom < ZOOM_CONTEO)}
                deleteKeyCode={null}
                // Las flechas moverían lo elegido solo en pantalla, sin avisar que falta guardar.
                disableKeyboardA11y
                // Al dibujar, el clic izquierdo es de la herramienta: la vista se mueve con el derecho o el central.
                panOnDrag={!dibujando || editor.herramienta === 'elegir' || editor.herramienta === 'borrar' ? true : [1, 2]}
                zoomOnDoubleClick={!dibujando}
                selectionKeyCode={dibujando ? null : 'Shift'}
                nodesConnectable={false}
                fitView
                fitViewOptions={vistaInicial}
                minZoom={0.1}
                proOptions={{ hideAttribution: true }}
              >
                <Background gap={20} />
                {!enfoque && <EncuadrarImagen />}
                {dibujando ? (
                  <>
                    <CapaDibujo editor={editor} guias={guias} />
                    <Panel position="center-left">
                      <BarraDibujo editor={editor} />
                    </Panel>
                  </>
                ) : (
                  <ExportarDiagrama />
                )}
                <Controls showInteractive={false} />
                <AtajosVista alEncuadrar={encuadrar} />
              </ReactFlow>
            </ContextoPlano.Provider>
          )
        )}
      </MarcoPanel>

      {plano && (
        <>
          <AvisoDibujo
            conCambios={editor.conCambios}
            conflicto={!!conflicto}
            guardando={dibujar.isPending}
            alUsarElOtro={() => {
              if (conflicto) cliente.setQueryData(clavePlano(pisoId), conflicto)
              setConflicto(null)
              editor.terminar()
            }}
            alGuardarElMio={() => conflicto && alGuardarDibujo(conflicto.dibujo_version)}
            alSeguir={() => setConflicto(null)}
          />
          <DialogoGenerar
            abierto={generar}
            alCerrar={() => setGenerar(false)}
            tieneFondo={plano.tiene_fondo}
            tieneDibujo={!!plano.dibujo}
            generando={generando}
            alGenerar={(o) => void alGenerar(o)}
          />
          <DialogoCopiarPlano
            pisoId={plano.piso.id}
            sedeId={plano.piso.sede.id}
            edificioId={plano.piso.edificio.id}
            abierto={copiar}
            alCambiarAbierto={setCopiar}
          />
          <DialogoLugar
            nivel="ambiente"
            padre={{ nivel: 'piso', id: plano.piso.id }}
            lugar={null}
            abierto={nuevoAmbiente}
            alCambiarAbierto={setNuevoAmbiente}
          />
          <DialogoTraslado
            traslado={traslado}
            guardando={trasladar.isPending}
            error={errorTraslado}
            alConfirmar={confirmarTraslado}
            alCancelar={cancelarTraslado}
          />
        </>
      )}
    </>
  )
}
