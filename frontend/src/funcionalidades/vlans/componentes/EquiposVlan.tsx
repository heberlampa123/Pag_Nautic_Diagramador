import { useEquiposVlan } from '../hooks'

/** La VLAN elegida en la leyenda: su red en el router y sus equipos con la IP que tienen. Primero los del diagrama. */
export function EquiposVlan({ vlanId, presentes, alElegir }: { vlanId: number; presentes: Set<number>; alElegir: (dispositivoId: number) => void }) {
  const { data, isPending, isError } = useEquiposVlan(vlanId)
  if (isPending) return <p className="text-xs text-muted-foreground">Cargando…</p>
  if (isError) return <p className="text-xs text-destructive">No se pudieron cargar sus equipos.</p>
  const equipos = [...data.equipos].sort((a, b) => Number(presentes.has(b.id)) - Number(presentes.has(a.id)))
  const fuera = equipos.filter((e) => !presentes.has(e.id)).length
  return (
    <div className="grid grid-cols-[minmax(0,1fr)] gap-1 border-t pt-2 text-xs">
      {data.redes.map((r) => (
        <p key={r.router} title={r.dhcp ? `DHCP: ${r.dhcp}` : 'DHCP apagado'}>
          <span className="font-mono">{r.red}</span> <span className="text-muted-foreground">en {r.router}</span>
        </p>
      ))}
      {data.redes.length === 0 && <p className="text-amber-700 dark:text-amber-400">Sin red en ningún router.</p>}
      {/* Plegada: abierta llega hasta la barra de herramientas del diagrama. */}
      <details>
        <summary className="cursor-pointer text-muted-foreground">
          {equipos.length === 1 ? '1 equipo' : `${equipos.length} equipos`}
          {fuera > 0 && ` · ${fuera} fuera de aquí`}
        </summary>
        <ul className="mt-1 grid max-h-32 grid-cols-[minmax(0,1fr)] gap-px overflow-auto">
          {equipos.map((e) => (
            <li key={e.id}>
              <button
                type="button"
                title={e.ubicacion}
                disabled={!presentes.has(e.id)}
                onClick={() => alElegir(e.id)}
                className="flex w-full items-center gap-2 rounded px-1 py-0.5 text-left outline-none enabled:cursor-pointer enabled:hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset disabled:opacity-60"
              >
                <span className="min-w-0 flex-1 truncate">{e.nombre}</span>
                <span className={`font-mono ${e.origen === 'apipa' ? 'text-amber-700 dark:text-amber-400' : 'text-muted-foreground'}`}>{e.ip ?? '—'}</span>
              </button>
            </li>
          ))}
        </ul>
      </details>
    </div>
  )
}
