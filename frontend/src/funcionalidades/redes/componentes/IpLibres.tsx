import { useIpLibres } from '../hooks'

/** Algunas IP libres de la red donde está el equipo; al presionar una se llena el formulario. */
export function IpLibres({ dispositivoId, elegida, alElegir }: { dispositivoId: number; elegida: string; alElegir: (ip: string, prefijo: number, puerta: string) => void }) {
  const { data } = useIpLibres(dispositivoId)
  if (!data) return null
  return (
    <div className="grid gap-1">
      <p className="text-xs text-muted-foreground">{data.libres.length ? `Libres en ${data.red}:` : `No quedan IP libres en ${data.red}.`}</p>
      <div className="flex flex-wrap gap-1">
        {data.libres.map((ip) => (
          <button
            key={ip}
            type="button"
            aria-pressed={ip === elegida}
            onClick={() => alElegir(ip, data.prefijo, data.puerta_enlace)}
            className="cursor-pointer rounded-md border px-1.5 py-0.5 font-mono text-xs outline-none hover:border-primary/60 hover:bg-primary/5 focus-visible:ring-3 focus-visible:ring-ring/50 aria-pressed:border-primary aria-pressed:bg-primary/10"
          >
            {ip}
          </button>
        ))}
      </div>
    </div>
  )
}
