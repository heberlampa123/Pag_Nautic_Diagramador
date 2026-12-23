/** Cuánto está ocupado: azul, ámbar desde 80 % y rojo desde 95 %. */
export function BarraUso({ usados, total }: { usados: number; total: number }) {
  const porcentaje = total ? (usados / total) * 100 : 0
  const color = porcentaje >= 95 ? 'bg-red-500' : porcentaje >= 80 ? 'bg-amber-500' : 'bg-primary'
  return (
    <div className="w-40">
      <span className="flex justify-between text-xs tabular-nums">
        <span>
          {usados} de {total}
        </span>
        <span className="text-muted-foreground">{usados > 0 && porcentaje < 1 ? '<1' : Math.round(porcentaje)} %</span>
      </span>
      <span className="mt-1 block h-1.5 overflow-hidden rounded-full bg-muted">
        <span className={`block h-full rounded-full ${color}`} style={{ width: `${porcentaje}%`, minWidth: usados ? 4 : 0 }} />
      </span>
    </div>
  )
}
