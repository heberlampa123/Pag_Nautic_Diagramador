import { TableCell } from '@/componentes/ui/table'

/** Ubicación de un equipo en una lista: lo cercano arriba y lo general debajo; sin ubicación, «Por ubicar». */
export function CeldaUbicacion({ lineas, montaje }: { lineas: [string, string] | null; montaje?: string | null }) {
  return (
    <TableCell className="whitespace-normal">
      {lineas ? (
        <>
          {lineas[0]}
          {montaje && ` · ${montaje}`}
          <span className="block text-xs text-muted-foreground">{lineas[1]}</span>
        </>
      ) : (
        <span className="text-amber-600 dark:text-amber-400">Por ubicar</span>
      )}
    </TableCell>
  )
}
