import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { atajosEnPantalla } from '@/hooks/useAtajos'

/** «Ctrl+S» son dos teclas; «+» es una. */
const partes = (teclas: string) => (teclas === '+' ? [teclas] : teclas.split('+'))

/** Los atajos de la pantalla actual (tecla «?» o el menú del usuario). */
export function VentanaAtajos({ abierta, alCambiar }: { abierta: boolean; alCambiar: (v: boolean) => void }) {
  return (
    <Dialog open={abierta} onOpenChange={alCambiar}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Atajos de teclado</DialogTitle>
          <DialogDescription>Los que funcionan en esta pantalla.</DialogDescription>
        </DialogHeader>
        {abierta &&
          atajosEnPantalla().map((g) => (
            <section key={g.titulo}>
              <h3 className="mb-1 text-xs font-medium text-muted-foreground">{g.titulo}</h3>
              <ul className="divide-y rounded-lg border">
                {g.atajos.map((a) => (
                  <li key={a.teclas} className="flex items-center justify-between gap-4 px-3 py-1.5">
                    <span>{a.texto}</span>
                    <span className="flex shrink-0 gap-1">
                      {partes(a.teclas).map((t) => (
                        <kbd key={t} className="min-w-6 rounded border bg-muted px-1.5 py-0.5 text-center font-mono text-xs">
                          {t}
                        </kbd>
                      ))}
                    </span>
                  </li>
                ))}
              </ul>
            </section>
          ))}
      </DialogContent>
    </Dialog>
  )
}
