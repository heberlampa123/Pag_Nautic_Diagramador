import { contar } from '@/lib/textos'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { Button } from '@/componentes/ui/button'

interface Props {
  pagina: number
  ultima: number
  total: number
  alCambiar: (pagina: number) => void
}

export function Paginacion({ pagina, ultima, total, alCambiar }: Props) {
  return (
    <div className="flex items-center justify-between gap-2 pt-3 text-sm text-muted-foreground">
      <span>{contar(total, 'registro', 'registros')}</span>
      <div className="flex items-center gap-2">
        <Button variant="outline" size="icon" disabled={pagina <= 1} onClick={() => alCambiar(pagina - 1)} aria-label="Página anterior">
          <ChevronLeft />
        </Button>
        <span>
          Página {pagina} de {Math.max(ultima, 1)}
        </span>
        <Button variant="outline" size="icon" disabled={pagina >= ultima} onClick={() => alCambiar(pagina + 1)} aria-label="Página siguiente">
          <ChevronRight />
        </Button>
      </div>
    </div>
  )
}
