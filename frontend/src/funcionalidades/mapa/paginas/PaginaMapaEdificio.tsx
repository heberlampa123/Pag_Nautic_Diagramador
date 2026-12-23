import { contar } from '@/lib/textos'
import { useEffect, useMemo, useRef, useState } from 'react'
import { isAxiosError } from 'axios'
import { ArrowLeft, Building2, ChevronRight, DoorOpen, Download, Network, Plus, Search } from 'lucide-react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { PaginaNoEncontrada, PaginaSinAcceso } from '@/componentes/comunes/PaginasEstado'
import { dos, sigla, siglaPiso } from '@/lib/siglas'
import { Entrada, Lecturas, Pista, Placa, Seccion, VolverPanel } from '@/componentes/comunes/PanelLateral'
import { Badge } from '@/componentes/ui/badge'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { useDispositivos } from '@/funcionalidades/dispositivos/hooks'
import { DialogoLugar } from '@/funcionalidades/infraestructura/componentes/DialogoLugar'
import { DiagramaFisicoPiso } from '@/funcionalidades/topologia/componentes/DiagramaFisicoPiso'
import { RanuraAyuda, RanuraBarra, RanuraHerramientas } from '@/funcionalidades/topologia/ranuras'
import { DiagramaLogicoAmbiente } from '@/funcionalidades/topologia/componentes/DiagramaLogicoAmbiente'
import { DiagramaLogicoGeneral } from '@/funcionalidades/topologia/componentes/DiagramaLogicoGeneral'
import { COLUMNA_TOPOLOGIA } from '@/funcionalidades/topologia/prueba'
import { SelectorEdificio } from '../componentes/SelectorEdificio'
import { VistaCableadoVertical } from '../componentes/VistaCableadoVertical'
import { VistaEdificio2D } from '../componentes/VistaEdificio2D'
import { construirEscena } from '../escena'
import { exportarPng } from '../exportar'
import { exportarActual, useHayExportador, useRegistrarExportador } from '@/funcionalidades/topologia/exportar'
import { useEdificios, useMapa } from '../hooks'
import type { AmbienteMapa, MapaEdificio, PisoMapa } from '../tipos'
import { usePaleta } from '../vista'

const ULTIMO = 'mapa.edificio'

type Vista = 'infraestructura' | 'topologia' | 'logica'

const nombreAmbiente = (a: AmbienteMapa) => (a.es_area_comun ? 'Áreas comunes' : a.nombre)

/**
 * Navegación visual de las topologías: edificio (solo pisos) → piso (su topología sobre el plano)
 * y, en la lógica, → ambiente. Todo en la misma pantalla; el nivel actual va en la URL
 * (?piso=…&ambiente=…&vista=topologia).
 */
export default function PaginaMapaEdificio({ logica = false }: { logica?: boolean }) {
  const parametro = Number(useParams().id) || null
  const navegar = useNavigate()
  const paleta = usePaleta()
  const [parametros, setParametros] = useSearchParams()
  const pisoId = Number(parametros.get('piso')) || null
  const ambienteId = Number(parametros.get('ambiente')) || null
  const pedida = parametros.get('vista')
  const nivel = ambienteId ? 'ambiente' : pisoId ? 'piso' : 'edificio'
  // Cada menú es su propio modo: la física (infraestructura o topología) y la lógica (diagrama general del edificio
  // o del piso, y el diagrama lógico del ambiente), sin mezclarse.
  // El piso de la topología física muestra su topología; el plano se edita en Sedes y ambientes.
  const vista: Vista = logica ? 'logica' : pedida === 'topologia' || pisoId ? 'topologia' : 'infraestructura'

  const edificios = useEdificios()
  const edificioId = parametro ?? (Number(localStorage.getItem(ULTIMO)) || edificios.data?.[0]?.id || null)
  const { data: mapa, error, isPending } = useMapa(edificioId)
  const [pisoElegido, setPisoElegido] = useState<number | null>(null)
  const [ambienteElegido, setAmbienteElegido] = useState<number | null>(null)
  const [resaltado, setResaltado] = useState<number | null>(null)
  const [buscar, setBuscar] = useState('')
  const [termino, setTermino] = useState('')
  const [nuevoPiso, setNuevoPiso] = useState(false)
  const [nuevoAmbiente, setNuevoAmbiente] = useState<number | null>(null)
  const svg = useRef<SVGSVGElement>(null)
  const [ranura, setRanura] = useState<HTMLDivElement | null>(null)
  const [barra, setBarra] = useState<HTMLDivElement | null>(null)
  const [ayuda, setAyuda] = useState<HTMLSpanElement | null>(null)
  const escena = useMemo(() => (mapa ? construirEscena(mapa) : null), [mapa])
  // Exportar PNG: cada diagrama registra el suyo; la fachada del edificio, aquí.
  const hayExportador = useHayExportador()
  const fachada = !logica && nivel === 'edificio' && vista === 'infraestructura'
  const exportadorFachada = useMemo(
    () =>
      fachada
        ? async (nombre: string) => {
            if (svg.current) await exportarPng(svg.current, `${nombre}.png`, paleta.fondo)
          }
        : null,
    [fachada, paleta.fondo],
  )
  useRegistrarExportador(exportadorFachada)

  useEffect(() => {
    const t = setTimeout(() => setTermino(buscar.trim()), 300)
    return () => clearTimeout(t)
  }, [buscar])
  useEffect(() => {
    if (edificioId) localStorage.setItem(ULTIMO, String(edificioId))
  }, [edificioId])
  // Al cambiar de nivel se limpia lo elegido en el anterior.
  useEffect(() => {
    setPisoElegido(null)
    setAmbienteElegido(null)
  }, [edificioId, pisoId, ambienteId, vista])

  // En la topología física un enlace a un ambiente abre su piso.
  useEffect(() => {
    if (logica || !ambienteId) return
    const p = new URLSearchParams(parametros)
    p.delete('ambiente')
    setParametros(p, { replace: true })
  }, [logica, ambienteId, parametros, setParametros])

  const encontrados = useDispositivos({
    buscar: termino,
    tipo_id: null,
    estado: null,
    pendientes: false,
    page: 1,
    por_pagina: 8,
    edificio_id: edificioId,
  })

  if (isAxiosError(error) && error.response?.status === 403) return <PaginaSinAcceso />
  if (isAxiosError(error) && error.response?.status === 404) return <PaginaNoEncontrada />

  const piso = mapa?.pisos.find((p) => p.id === pisoId) ?? null
  const ambiente = piso?.ambientes.find((a) => a.id === ambienteId) ?? null

  // En la topología física no se entra al ambiente: el piso ya muestra su distribución. Solo la lógica lo abre.
  function ir(piso: number | null, ambiente: number | null, v: Vista = vista) {
    const p = new URLSearchParams()
    if (piso) p.set('piso', String(piso))
    if (ambiente && logica) p.set('ambiente', String(ambiente))
    if (v !== (logica ? 'logica' : 'infraestructura')) p.set('vista', v)
    setParametros(p)
  }

  // Nombre del archivo según lo que está en pantalla: edificio, piso o ambiente, y la vista.
  const nombreImagen = [
    mapa?.edificio.nombre,
    piso?.nombre,
    ambiente && nombreAmbiente(ambiente),
    logica ? 'logica' : nivel === 'edificio' ? (vista === 'topologia' ? 'cableado-vertical' : 'fachada') : 'fisica',
  ]
    .filter(Boolean)
    .join('-')

  const pisoParaAmbiente = pisoId ?? pisoElegido

  return (
    <div className="-m-4 grid h-[calc(100vh-4rem)] grid-cols-1 grid-rows-[auto_auto_1fr_auto_auto] overflow-hidden lg:-m-6 lg:grid-cols-[220px_1fr_340px] lg:grid-rows-[auto_1fr_auto]">
      <header className="col-span-full flex flex-wrap items-center gap-2 border-b bg-card px-3 py-2 text-sm">
        <SelectorEdificio
          edificios={edificios.data ?? []}
          edificioId={edificioId}
          alElegir={(id) => navegar(`/topologia-${logica ? 'logica' : 'fisica'}/${id}`)}
        />
        <span className="flex-1" />
        {!logica && nivel === 'edificio' && (
          <div className="flex rounded-lg border p-0.5" role="group" aria-label="Vista">
            {(
              [
                // En el edificio, Topología es el cableado vertical entre los racks de cada piso.
                ['infraestructura', 'Edificio', Building2],
                ['topologia', 'Topología', Network],
              ] as const
            ).map(([v, texto, Icono]) => (
              <Button key={v} size="sm" variant={vista === v ? 'default' : 'ghost'} aria-pressed={vista === v} onClick={() => ir(pisoId, ambienteId, v)}>
                <Icono /> {texto}
              </Button>
            ))}
          </div>
        )}
        {hayExportador && (
          <Button variant="outline" size="sm" onClick={() => void exportarActual(nombreImagen)} title="Descargar el diagrama como imagen">
            <Download /> Exportar PNG
          </Button>
        )}
        {nivel !== 'edificio' && (
          <div className="flex w-full flex-wrap items-center gap-3">
            {/* Del ambiente (lógica) al piso; del piso al edificio dibujado, aunque se haya entrado por su topología. */}
            <Button
              variant="outline"
              size="sm"
              onClick={() => (nivel === 'ambiente' ? ir(pisoId, null) : ir(null, null, logica ? 'logica' : 'infraestructura'))}
            >
              <ArrowLeft /> {nivel === 'ambiente' ? 'Volver al piso' : 'Volver al edificio'}
            </Button>
            {ambiente && (
              <span className="flex items-center gap-1 text-muted-foreground">
                {piso?.nombre} <ChevronRight className="size-4" /> <b className="text-foreground">{nombreAmbiente(ambiente)}</b>
              </span>
            )}
            {/* Aquí pone su botón de guardar el diagrama abierto. */}
            <div ref={setBarra} className="ml-auto flex flex-wrap items-center gap-2" />
          </div>
        )}
      </header>

      <aside className="flex flex-col gap-4 overflow-auto border-b bg-card p-3 lg:border-r lg:border-b-0">
        <div className="relative">
          <Search className="absolute top-2.5 left-2 size-4 text-muted-foreground" aria-hidden />
          <Input
            className="pl-7"
            placeholder="Buscar equipo"
            value={buscar}
            onChange={(e) => setBuscar(e.target.value)}
            aria-label="Buscar equipo"
          />
        </div>
        {termino.length >= 2 && (
          <div className="flex flex-col gap-1">
            {(encontrados.data?.data ?? []).flatMap((d) => (d.ubicacion ? [{ ...d, ubicacion: d.ubicacion }] : [])).map((d) => (
              <button
                key={d.id}
                type="button"
                className="rounded-md border bg-background px-2 py-1 text-left text-xs transition-colors hover:border-primary hover:bg-accent"
                onClick={() => {
                  setResaltado(d.ubicacion.piso_id)
                  ir(d.ubicacion.piso_id, d.ubicacion.ambiente_id)
                }}
              >
                <span className="font-medium">{d.nombre}</span>
                <br />
                <span className="text-muted-foreground">{d.ubicacion.nombre.split(' / ').slice(2).join(' · ')}</span>
              </button>
            ))}
            {encontrados.data?.data.length === 0 && <span className="text-xs text-muted-foreground">Sin resultados</span>}
          </div>
        )}
        {mapa?.puede_gestionar && !logica && (
          <Seccion titulo="Estructura">
            <div className="grid grid-cols-2 gap-1.5">
              <Button variant="outline" size="sm" onClick={() => setNuevoPiso(true)} title="Agregar un piso al edificio">
                <Plus /> Piso
              </Button>
              <Button
                variant="outline"
                size="sm"
                title="Agregar un ambiente al piso"
                onClick={() => (pisoParaAmbiente ? setNuevoAmbiente(pisoParaAmbiente) : toast.info('Elija o abra un piso.'))}
              >
                <Plus /> Ambiente
              </Button>
            </div>
          </Seccion>
        )}
        {/* Aquí se dibujan los tipos de equipo y los cables del diagrama abierto. */}
        <div ref={setRanura} />
      </aside>

      <RanuraHerramientas.Provider value={ranura}>
      <RanuraBarra.Provider value={barra}>
      <RanuraAyuda.Provider value={ayuda}>
      <main
        className="relative min-h-80 overflow-hidden bg-canvas"
        style={{ background: nivel === 'edificio' && vista === 'infraestructura' ? paleta.fondo : undefined }}
      >
        {!edificioId && !edificios.isPending ? (
          <p className="p-4 text-sm text-muted-foreground">No hay edificios registrados.</p>
        ) : isPending || !escena || !mapa ? (
          <p className="p-4 text-sm text-muted-foreground">Cargando…</p>
        ) : (
          // La clave reinicia la animación de entrada en cada cambio de nivel o de vista.
          <div key={`${pisoId}-${ambienteId}-${vista}`} className="size-full animate-in duration-300 fade-in zoom-in-95">
            {logica && nivel !== 'ambiente' && (
              // Diagrama lógico general del edificio o del piso; los ambientes se abren desde el panel derecho.
              <DiagramaLogicoGeneral
                clave={pisoId ? `piso-${pisoId}` : `edificio-${mapa.edificio.id}`}
                pisoIds={pisoId ? [pisoId] : mapa.pisos.map((p) => p.id)}
                alPresionarFondo={() => setPisoElegido(null)}
                alAbrirAmbiente={(id) => {
                  const dePiso = mapa.pisos.find((p) => p.ambientes.some((a) => a.id === id))
                  if (dePiso) ir(dePiso.id, id)
                }}
              />
            )}
            {nivel === 'edificio' && vista === 'topologia' && (
              <VistaCableadoVertical edificioId={mapa.edificio.id} alAbrirPiso={(piso) => ir(piso, null)} alPresionarFondo={() => setPisoElegido(null)} />
            )}
            {nivel === 'edificio' && vista === 'infraestructura' && (
              <div className="size-full p-3">
                <VistaEdificio2D
                  ref={svg}
                  escena={escena}
                  nombre={`${mapa.edificio.sede.nombre} · ${mapa.edificio.nombre}`}
                  seleccion={pisoElegido}
                  resaltado={resaltado}
                  alSeleccionar={setPisoElegido}
                  alAbrir={(id) => ir(id, null)}
                />
              </div>
            )}
            {nivel === 'piso' && vista === 'topologia' && pisoId && (
              <DiagramaFisicoPiso
                edificioId={mapa.edificio.id}
                pisoId={pisoId}
                ambienteElegido={ambienteElegido}
                alElegirAmbiente={setAmbienteElegido}
              />
            )}
            {nivel === 'ambiente' && vista === 'logica' && ambienteId && <DiagramaLogicoAmbiente ambienteId={ambienteId} />}
          </div>
        )}
      </main>
      </RanuraAyuda.Provider>
      </RanuraBarra.Provider>
      </RanuraHerramientas.Provider>

      <aside id={COLUMNA_TOPOLOGIA} className="columna-topologia overflow-auto border-t bg-card p-3 lg:border-t-0 lg:border-l">
        {mapa &&
          (nivel === 'edificio' ? (
            <PanelEdificio
              mapa={mapa}
              pisoElegido={pisoElegido}
              logica={logica}
              alElegir={setPisoElegido}
              alAbrir={(id) => ir(id, null)}
              alAbrirAmbiente={logica ? (pisoId, id) => ir(pisoId, id) : undefined}
            />
          ) : nivel === 'piso' && piso ? (
            (() => {
              const elegido = piso.ambientes.find((a) => a.id === ambienteElegido)
              return elegido ? (
                <PanelAmbiente
                  mapa={mapa}
                  ambiente={elegido}
                  logica={logica}
                  alAbrir={logica ? () => ir(piso.id, elegido.id) : undefined}
                  alVolver={() => setAmbienteElegido(null)}
                />
              ) : (
                <PanelPiso
                  piso={piso}
                  logica={logica}
                  alElegirAmbiente={setAmbienteElegido}
                  alAbrirAmbiente={logica ? (id) => ir(piso.id, id) : undefined}
                />
              )
            })()
          ) : (
            ambiente && <PanelAmbiente mapa={mapa} ambiente={ambiente} logica={logica} />
          ))}
      </aside>

      <footer className="col-span-full flex items-center gap-4 overflow-hidden border-t bg-background px-3 py-1 text-xs whitespace-nowrap text-muted-foreground">
        {mapa && (
          <>
            <span>Pisos: {mapa.totales.pisos}</span>
            <span>Ambientes: {mapa.totales.ambientes}</span>
            <span>Equipos: {mapa.totales.equipos}</span>
            {!logica && <span>Puertos libres en switches: {mapa.totales.puertos_libres}</span>}
            {/* Los diagramas con puntero y mano ponen aquí su ayuda, que cambia con el modo. */}
            <span ref={setAyuda} className="hidden md:inline" />
            <span className="hidden md:inline">
              {logica
                ? nivel !== 'ambiente' && 'Clic en un equipo: su detalle e IP · Abra un piso o un ambiente desde el panel derecho'
                : nivel === 'edificio' && 'Clic en un piso: ver datos · Doble clic: abrirlo'}
            </span>
          </>
        )}
      </footer>

      {mapa && (
        <>
          <DialogoLugar
            nivel="piso"
            padre={{ nivel: 'edificio', id: mapa.edificio.id }}
            lugar={null}
            abierto={nuevoPiso}
            alCambiarAbierto={setNuevoPiso}
          />
          <DialogoLugar
            nivel="ambiente"
            padre={nuevoAmbiente ? { nivel: 'piso', id: nuevoAmbiente } : null}
            lugar={null}
            abierto={!!nuevoAmbiente}
            alCambiarAbierto={(v) => !v && setNuevoAmbiente(null)}
          />
        </>
      )}
    </div>
  )
}

function totales(piso: PisoMapa) {
  const suma = (k: 'equipos' | 'alertas' | 'puertos_libres') => piso.ambientes.reduce((s, a) => s + (a.resumen?.[k] ?? 0), 0)
  return {
    ambientes: piso.ambientes.filter((a) => !a.es_area_comun).length,
    equipos: suma('equipos'),
    alertas: suma('alertas'),
    puertos: suma('puertos_libres'),
  }
}

function DatosPiso({ piso, logica = false }: { piso: PisoMapa; logica?: boolean }) {
  const t = totales(piso)
  return (
    <Lecturas
      items={[
        { etiqueta: 'Ambientes', valor: t.ambientes },
        { etiqueta: 'Equipos', valor: t.equipos },
        { etiqueta: 'En alerta', valor: t.alertas, alerta: t.alertas > 0 },
        ...(logica ? [] : [{ etiqueta: 'Puertos libres', valor: t.puertos }]),
      ]}
    />
  )
}

/** Nivel edificio: el piso elegido con su botón «Abrir», o la lista de pisos. */
function PanelEdificio({
  mapa,
  pisoElegido,
  logica,
  alElegir,
  alAbrir,
  alAbrirAmbiente,
}: {
  mapa: MapaEdificio
  pisoElegido: number | null
  logica: boolean
  alElegir: (id: number | null) => void
  alAbrir: (id: number) => void
  alAbrirAmbiente?: (pisoId: number, id: number) => void
}) {
  const [ambienteId, setAmbienteId] = useState<number | null>(null)
  const piso = mapa.pisos.find((p) => p.id === pisoElegido)
  const ambiente = piso?.ambientes.find((a) => a.id === ambienteId)
  if (piso && ambiente) {
    return (
      <PanelAmbiente
        mapa={mapa}
        ambiente={ambiente}
        logica={logica}
        alAbrir={alAbrirAmbiente && (() => alAbrirAmbiente(piso.id, ambiente.id))}
        alVolver={() => setAmbienteId(null)}
      />
    )
  }
  if (piso) {
    return (
      <div className="grid gap-4">
        <Placa sigla={siglaPiso(piso.nivel)} tipo="Piso" nombre={piso.nombre} detalle={mapa.edificio.nombre} />
        <DatosPiso piso={piso} logica={logica} />
        <Button className="w-full" onClick={() => alAbrir(piso.id)}>
          <DoorOpen /> Abrir piso
        </Button>
        <AmbientesPiso
          piso={piso}
          alElegirAmbiente={setAmbienteId}
          alAbrirAmbiente={alAbrirAmbiente && ((id) => alAbrirAmbiente(piso.id, id))}
        />
      </div>
    )
  }
  return (
    <div className="grid gap-4">
      <Placa sigla={sigla(mapa.edificio.nombre)} tipo="Edificio" nombre={mapa.edificio.nombre} detalle={mapa.edificio.sede.nombre} />
      <Lecturas
        items={[
          { etiqueta: 'Pisos', valor: mapa.totales.pisos },
          { etiqueta: 'Equipos', valor: mapa.totales.equipos },
        ]}
      />
      <Seccion titulo="Pisos" cuenta={mapa.pisos.length}>
        <div>
          {[...mapa.pisos].reverse().map((p) => {
            const t = totales(p)
            return (
              <Entrada
                key={p.id}
                indice={siglaPiso(p.nivel)}
                nombre={p.nombre}
                detalle={contar(t.ambientes, 'ambiente', 'ambientes')}
                equipos={t.equipos}
                alerta={t.alertas > 0}
                onClick={() => alElegir(p.id)}
                alAbrir={() => alAbrir(p.id)}
              />
            )
          })}
          {!mapa.pisos.length && <p className="text-sm text-muted-foreground">El edificio no tiene pisos.</p>}
        </div>
      </Seccion>
      <Pista>«Abrir» entra al piso. Un clic en el piso muestra sus datos; un clic en el fondo del dibujo vuelve aquí.</Pista>
    </div>
  )
}

interface PropsAmbientes {
  piso: PisoMapa
  alElegirAmbiente: (id: number) => void
  /** Solo en la lógica se entra al ambiente. */
  alAbrirAmbiente?: (id: number) => void
}

function AmbientesPiso({ piso, alElegirAmbiente, alAbrirAmbiente }: PropsAmbientes) {
  return (
    <Seccion titulo="Ambientes" cuenta={piso.ambientes.length}>
      <div>
        {piso.ambientes.map((a, i) => (
          <Entrada
            key={a.id}
            indice={dos(i + 1)}
            nombre={nombreAmbiente(a)}
            detalle={a.es_area_comun ? 'Pasillos y espacios del piso' : a.tipo}
            equipos={a.resumen ? a.resumen.equipos : null}
            alerta={!!a.resumen?.alertas}
            onClick={() => alElegirAmbiente(a.id)}
            alAbrir={alAbrirAmbiente && a.resumen ? () => alAbrirAmbiente(a.id) : undefined}
          />
        ))}
      </div>
    </Seccion>
  )
}

function PanelPiso({
  piso,
  logica,
  alElegirAmbiente,
  alAbrirAmbiente,
}: PropsAmbientes & { logica: boolean }) {
  return (
    <div className="grid gap-4">
      <Placa sigla={siglaPiso(piso.nivel)} tipo="Piso" nombre={piso.nombre} detalle={`Nivel ${piso.nivel}`} />
      <DatosPiso piso={piso} logica={logica} />
      <AmbientesPiso piso={piso} alElegirAmbiente={alElegirAmbiente} alAbrirAmbiente={alAbrirAmbiente} />
      <Pista>{logica ? '«Abrir» entra al ambiente. Un clic en el ambiente muestra sus datos.' : 'Elija un ambiente aquí o en el diagrama para ver sus datos.'}</Pista>
    </div>
  )
}

/** Datos del ambiente; con `alAbrir`, el botón para entrar en él. */
function PanelAmbiente({
  mapa,
  ambiente: a,
  logica,
  alAbrir,
  alVolver,
}: {
  mapa: MapaEdificio
  ambiente: AmbienteMapa
  logica: boolean
  alAbrir?: () => void
  alVolver?: () => void
}) {
  const r = a.resumen
  const lista = mapa.pisos.flatMap((p) => p.ambientes.map((x) => ({ x, p })))
  const nombre = (id: number) => {
    const e = lista.find((y) => y.x.id === id)
    return e ? `${e.p.nombre} · ${nombreAmbiente(e.x)}` : '—'
  }
  const troncales = mapa.troncales.filter((t) => t.a === a.id || t.b === a.id)
  const externos = mapa.externos.filter((e) => e.ambiente_id === a.id)
  const tipos = r
    ? ([
        ['Routers y firewalls', r.routers],
        ['Switches', r.switches],
        ['Access points', r.aps],
        ['Equipos finales', r.finales],
        ...(logica ? [] : ([['Racks', r.racks]] as const)),
      ] as const)
    : []
  return (
    <div className="grid gap-4">
      {alVolver && <VolverPanel texto="Volver al piso" onClick={alVolver} />}
      <Placa
        sigla={a.codigo ?? sigla(nombreAmbiente(a))}
        tipo="Ambiente"
        nombre={nombreAmbiente(a)}
        detalle={a.tipo}
        extra={a.es_principal && <Badge className="mt-1 bg-amber-500 text-black">Rack principal</Badge>}
      />
      {alAbrir && r && (
        <Button className="w-full" onClick={alAbrir}>
          <DoorOpen /> Abrir ambiente
        </Button>
      )}
      {r ? (
        <>
          <Lecturas
            items={[
              { etiqueta: 'Equipos', valor: r.equipos },
              { etiqueta: 'En alerta', valor: r.alertas, alerta: r.alertas > 0 },
              ...(logica ? [] : [{ etiqueta: 'Puertos libres', valor: r.puertos_libres }]),
            ]}
          />
          <Seccion titulo="Inventario">
            <dl className="grid gap-1 text-xs">
              {tipos.map(([etiqueta, valor]) => (
                <div key={etiqueta} className={`flex items-baseline gap-1 ${valor ? '' : 'text-muted-foreground'}`}>
                  <dt>{etiqueta}</dt>
                  <span className="mb-1 flex-1 border-b border-dotted border-muted-foreground/40" />
                  <dd className="font-mono tabular-nums">{dos(valor)}</dd>
                </div>
              ))}
            </dl>
          </Seccion>
          {logica ? (
            <Pista>Los equipos y sus enlaces se ven en el diagrama lógico del ambiente.</Pista>
          ) : (
            <Seccion titulo="Enlaces con otros ambientes" cuenta={troncales.length + externos.length}>
              {troncales.length + externos.length === 0 ? (
                <Pista>Sin cables hacia otros ambientes.</Pista>
              ) : (
                <div className="grid gap-1.5">
                  {troncales.map((t) => (
                    <Enlace key={t.id} medio={t.medio} nombre={nombre(t.a === a.id ? t.b : t.a)} cables={t.cables} />
                  ))}
                  {externos.map((e) => (
                    <Link key={`${e.destino.ambiente_id}-${e.medio}`} to={`/topologia-fisica/${e.destino.edificio_id}`} className="hover:underline">
                      <Enlace medio={e.medio} nombre={`↗ ${e.destino.nombre}`} cables={e.cables} />
                    </Link>
                  ))}
                </div>
              )}
            </Seccion>
          )}
        </>
      ) : (
        <Pista>Fuera de su ámbito: no puede ver su contenido.</Pista>
      )}
    </div>
  )
}

function Enlace({ medio, nombre, cables }: { medio: string; nombre: string; cables: number }) {
  const color = medio === 'fibra' ? '#ea580c' : '#2563eb'
  return (
    <div className="flex items-center gap-2 text-xs">
      <span className="flex w-5 shrink-0 items-center">
        <span className="h-[3px] w-full rounded-full" style={{ background: color }} />
      </span>
      <span className="min-w-0 flex-1 truncate">{nombre}</span>
      <span className="font-mono text-muted-foreground tabular-nums">
        {cables}×{medio === 'fibra' ? 'FO' : 'Cu'}
      </span>
    </div>
  )
}
