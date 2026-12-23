import { Check } from 'lucide-react'
import { textoSobre } from '../colores'

/** Muestras para elegir un color con un clic, y «Otro» para cualquier color. */
export function PaletaColores({ colores, valor, alElegir }: { colores: string[]; valor: string | null; alElegir: (color: string) => void }) {
  const propio = valor && !colores.includes(valor) ? valor : null
  return (
    <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="Color">
      {colores.map((c) => (
        <button
          key={c}
          type="button"
          aria-label={`Color ${c}`}
          aria-pressed={c === valor}
          onClick={() => alElegir(c)}
          className="flex size-7 cursor-pointer items-center justify-center rounded-md ring-1 ring-foreground/15 transition outline-none ring-inset hover:scale-110 focus-visible:ring-3 focus-visible:ring-ring/50"
          style={{ background: c, color: textoSobre(c) }}
        >
          {c === valor && <Check className="size-4" aria-hidden />}
        </button>
      ))}
      <label
        className={`relative flex h-7 cursor-pointer items-center gap-1.5 rounded-md border px-2 text-xs hover:bg-accent has-focus-visible:ring-3 has-focus-visible:ring-ring/50 ${propio ? 'border-primary text-primary' : 'text-muted-foreground'}`}
      >
        {propio && <span className="size-3 rounded-sm" style={{ background: propio }} />}
        Otro…
        <input type="color" className="absolute inset-0 cursor-pointer opacity-0" aria-label="Otro color" value={valor ?? '#2563eb'} onChange={(e) => alElegir(e.target.value)} />
      </label>
    </div>
  )
}
