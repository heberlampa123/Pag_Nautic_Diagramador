import { useMemo } from 'react'
import { Background, Controls, ReactFlow, type XYPosition } from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import { EncuadrarImagen } from './EncuadrarImagen'
import { posicionInicial } from '../grilla'
import { fondoVisible, useFondo, usePlano } from '../hooks'
import type { DispositivoPlano, Plano } from '../tipos'
import { AtajosVista } from '@/funcionalidades/topologia/componentes/AtajosVista'
import { ExportarDiagrama } from '@/funcionalidades/topologia/exportar'
import { DibujoPlano, nodoDibujo, type NodoDibujo } from './DibujoPlano'
import { Ambiente, Dispositivo, Fondo, type NodoAmbiente, type NodoDispositivo, type NodoFondo } from './NodosPlano'

type NodoPlano = NodoAmbiente | NodoFondo | NodoDibujo | NodoDispositivo

const TIPOS_NODO = { ambiente: Ambiente, fondo: Fondo, dibujo: DibujoPlano, dispositivo: Dispositivo }

/** Igual que en el editor del plano: sin posición guardada, en grilla dentro de su ambiente. */
const posicion = (plano: Plano, indice: Map<number, number>, d: DispositivoPlano): XYPosition =>
  d.x !== null && d.y !== null ? { x: d.x, y: d.y } : posicionInicial(plano, indice, d.ambiente_id, d.en_area_comun)

function construir(plano: Plano, fondo: string | null, ambienteId: number | null, elegido: number | null): NodoPlano[] {
  const nodos: NodoPlano[] = []
  if (fondo && plano.fondo && !ambienteId) {
    nodos.push({
      id: 'fondo',
      type: 'fondo',
      position: { x: plano.fondo.x, y: plano.fondo.y },
      width: plano.fondo.ancho ?? undefined,
      selectable: false,
      draggable: false,
      zIndex: -10,
      className: 'pointer-events-none!',
      data: { url: fondo },
    })
  }
  if (plano.dibujo && !ambienteId) nodos.push(nodoDibujo(plano.dibujo))
  const conteos = new Map(plano.ambientes.map((a) => [a.id, a.dispositivos_count]))
  for (const a of plano.ambientes) {
    if (ambienteId && a.id !== ambienteId) continue
    nodos.push({
      id: `a${a.id}`,
      type: 'ambiente',
      position: ambienteId ? { x: 0, y: 0 } : { x: a.x, y: a.y },
      width: a.ancho,
      height: a.alto,
      selected: a.id === elegido,
      data: {
        nombre: a.nombre,
        codigo: a.codigo,
        tipo: a.tipo,
        editable: false,
        enfocado: a.id === elegido,
        conteo: conteos.get(a.id) ?? 0,
        alejado: false,
        conFondo: !!fondo || !!plano.dibujo,
      },
    })
  }
  const indice = new Map<number, number>()
  for (const d of plano.dispositivos) {
    const p = posicion(plano, indice, d)
    if (ambienteId && d.ambiente_id !== ambienteId) continue
    nodos.push({
      id: `d${d.id}`,
      type: 'dispositivo',
      parentId: d.en_area_comun ? undefined : `a${d.ambiente_id}`,
      position: p,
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

/**
 * Plano del piso de solo lectura, para la navegación edificio → piso → ambiente. Con `ambienteId`
 * muestra solo ese ambiente, acercado. Para mover o redimensionar se usa la página del plano.
 */
export function VisorPlano({
  pisoId,
  ambienteId = null,
  ambienteElegido,
  alElegirAmbiente,
  alAbrirAmbiente,
  alElegirDispositivo,
}: {
  pisoId: number
  ambienteId?: number | null
  ambienteElegido: number | null
  alElegirAmbiente: (id: number | null) => void
  /** Sin él, el ambiente no se abre (la topología física se queda en el piso). */
  alAbrirAmbiente?: (id: number) => void
  alElegirDispositivo: (d: DispositivoPlano | null) => void
}) {
  const { data: plano, isPending } = usePlano(pisoId)
  const fondo = useFondo(plano)
  const nodos = useMemo(
    () => (plano ? construir(plano, fondoVisible(plano, fondo), ambienteId, ambienteElegido) : []),
    [plano, fondo, ambienteId, ambienteElegido],
  )

  if (isPending) return <p className="p-4 text-sm text-muted-foreground">Cargando…</p>
  if (!plano) return null

  return (
    <ReactFlow<NodoPlano>
      key={`${pisoId}-${ambienteId}`}
      nodes={nodos}
      nodeTypes={TIPOS_NODO}
      nodesDraggable={false}
      nodesConnectable={false}
      onNodeClick={(_, n) => {
        if (n.type === 'dispositivo') alElegirDispositivo(plano.dispositivos.find((d) => `d${d.id}` === n.id) ?? null)
        else if (n.type === 'ambiente') {
          alElegirDispositivo(null)
          alElegirAmbiente(Number(n.id.slice(1)))
        }
      }}
      onNodeDoubleClick={(_, n) => n.type === 'ambiente' && !ambienteId && alAbrirAmbiente?.(Number(n.id.slice(1)))}
      onPaneClick={() => {
        alElegirDispositivo(null)
        if (!ambienteId) alElegirAmbiente(null)
      }}
      deleteKeyCode={null}
      fitView
      fitViewOptions={{ padding: ambienteId ? 0.15 : 0.08, maxZoom: ambienteId ? 2.2 : 1.2 }}
      minZoom={0.05}
      maxZoom={4}
      proOptions={{ hideAttribution: true }}
    >
      <Background gap={20} />
      {!ambienteId && <EncuadrarImagen />}
      <ExportarDiagrama />
      <Controls showInteractive={false} />
      <AtajosVista ajuste={{ padding: ambienteId ? 0.15 : 0.08, maxZoom: ambienteId ? 2.2 : 1.2 }} />
    </ReactFlow>
  )
}
