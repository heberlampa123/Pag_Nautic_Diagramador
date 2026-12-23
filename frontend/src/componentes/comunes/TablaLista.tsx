import type { ReactNode } from 'react'
import { ChevronRight, type LucideIcon } from 'lucide-react'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/componentes/ui/table'
import type { TonoFicha } from './Ficha'

interface PropsTabla {
  columnas: string[]
  cargando: boolean
  error: boolean
  /** Texto cuando no hay filas; si las hay, no se indica. */
  vacio?: string | false
  children: ReactNode
}

/** Lista de una pantalla: cada `FilaLista` abre los detalles de lo que muestra. */
export function TablaLista({ columnas, cargando, error, vacio, children }: PropsTabla) {
  const mensaje = cargando ? 'Cargando…' : error ? 'No se pudo cargar la lista.' : vacio
  return (
    <div className="overflow-hidden rounded-xl border bg-card shadow-xs">
      <Table>
        <TableHeader>
          <TableRow>
            {columnas.map((c) => (
              <TableHead key={c}>{c}</TableHead>
            ))}
            <TableHead>
              <span className="sr-only">Abrir</span>
            </TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {mensaje && (
            <TableRow>
              <TableCell colSpan={columnas.length + 1} className={`text-center ${error ? 'text-destructive' : 'text-muted-foreground'}`}>
                {mensaje}
              </TableCell>
            </TableRow>
          )}
          {children}
        </TableBody>
      </Table>
    </div>
  )
}

/** Fila que se presiona entera para abrir los detalles. El nombre es además un enlace, para el teclado. */
export function FilaLista({ abierta, alAbrir, children }: { abierta: boolean; alAbrir: () => void; children: ReactNode }) {
  return (
    <TableRow
      data-state={abierta ? 'selected' : undefined}
      className="group cursor-pointer hover:bg-primary/5 has-focus-visible:bg-primary/5"
      onClick={(e) => {
        // El nombre ya es un enlace; seleccionar texto no abre los detalles.
        if (!(e.target as Element).closest('a, button') && !window.getSelection()?.toString()) alAbrir()
      }}
    >
      {children}
      <TableCell className="w-10">
        <ChevronRight
          className="ml-auto size-5 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:text-primary"
          aria-hidden
        />
      </TableCell>
    </TableRow>
  )
}

interface PropsNombre {
  icono: LucideIcon
  tono: TonoFicha
  detalle?: ReactNode
  /** Recibe las clases del enlace con el nombre. */
  enlace: (className: string) => ReactNode
}

export function NombreFila({ icono: Icono, tono, detalle, enlace }: PropsNombre) {
  return (
    <div className="flex items-center gap-3">
      <span className={`flex size-9 shrink-0 items-center justify-center rounded-lg border ${tono.fondo}`}>
        <Icono className={`size-5 ${tono.icono}`} aria-hidden />
      </span>
      <div>
        {enlace('rounded-sm font-medium outline-none transition-colors group-hover:text-primary focus-visible:ring-3 focus-visible:ring-ring/50')}
        {detalle && <span className="block text-xs text-muted-foreground">{detalle}</span>}
      </div>
    </div>
  )
}
