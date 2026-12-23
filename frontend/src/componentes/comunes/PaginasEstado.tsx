import type { LucideIcon } from 'lucide-react'
import { SearchX, ShieldX, TriangleAlert } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Button } from '@/componentes/ui/button'

function Estado({ icono: Icono, titulo, texto, volver }: { icono: LucideIcon; titulo: string; texto: string; volver?: boolean }) {
  return (
    <div className="flex flex-col items-center justify-center gap-3 py-24 text-center">
      <span className="flex size-16 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
        <Icono className="size-8" aria-hidden />
      </span>
      <h1 className="text-xl font-semibold">{titulo}</h1>
      <p className="max-w-md text-muted-foreground">{texto}</p>
      {volver && (
        <Button variant="outline" nativeButton={false} render={<Link to="/" />}>
          Ir al inicio
        </Button>
      )}
    </div>
  )
}

export function PaginaSinAcceso() {
  return <Estado icono={ShieldX} titulo="Sin acceso" texto="No tiene permiso para ver esta pantalla." volver />
}

export function PaginaNoEncontrada() {
  return <Estado icono={SearchX} titulo="Página no encontrada" texto="La dirección no existe." volver />
}

/** Error inesperado al dibujar una pantalla: se ofrece recargar en vez de la pantalla de desarrollo. */
export function PaginaError() {
  return (
    <div className="flex flex-col items-center justify-center gap-3 py-24 text-center">
      <span className="flex size-16 items-center justify-center rounded-2xl bg-destructive/10 text-destructive">
        <TriangleAlert className="size-8" aria-hidden />
      </span>
      <h1 className="text-xl font-semibold">No se pudo mostrar esta pantalla</h1>
      <p className="max-w-md text-muted-foreground">Ocurrió un error inesperado. Recargue la página; si se repite, avise al administrador.</p>
      <div className="flex gap-2">
        <Button onClick={() => window.location.reload()}>Recargar</Button>
        <Button variant="outline" nativeButton={false} render={<Link to="/" />}>
          Ir al inicio
        </Button>
      </div>
    </div>
  )
}
