import { useState, type MouseEvent } from 'react'
import { Check, Copy } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { copiar } from '@/lib/copiar'
import type { PasswordEntregada } from '../tipos'

interface Props {
  titulo: string
  entrega: PasswordEntregada
  terminar: string
  alTerminar: () => void
}

/** La contraseña temporal que generó el sistema. Es la única vez que se ve: después solo queda cifrada. */
export function EntregaPassword({ titulo, entrega: { usuario, password }, terminar, alTerminar }: Props) {
  const [copiado, setCopiado] = useState(false)

  async function alCopiar(e: MouseEvent<HTMLButtonElement>) {
    const listo = await copiar(`Usuario: ${usuario.usuario}\nContraseña temporal: ${password}`, e.currentTarget)
    setCopiado(listo)
    if (!listo) toast.error('No se pudo copiar: seleccione la contraseña y cópiela.')
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>{titulo}</DialogTitle>
        <DialogDescription>Entregue estos datos a {usuario.nombre}. Al entrar, el sistema le pedirá elegir su propia contraseña.</DialogDescription>
      </DialogHeader>
      <dl className="grid gap-3 rounded-xl border bg-muted/40 p-4">
        <div>
          <dt className="text-xs text-muted-foreground">Usuario</dt>
          <dd className="font-mono text-base select-all">{usuario.usuario}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">Contraseña temporal</dt>
          <dd className="font-mono text-xl font-semibold tracking-wide select-all">{password}</dd>
        </div>
        <Button type="button" variant="outline" autoFocus onClick={alCopiar} aria-live="polite">
          {copiado ? <Check className="text-emerald-600 dark:text-emerald-400" /> : <Copy />}
          {copiado ? 'Copiado' : 'Copiar usuario y contraseña'}
        </Button>
      </dl>
      <p className="text-xs text-muted-foreground">Solo se muestra ahora. Si se pierde, restablezca la contraseña y el sistema generará otra.</p>
      <DialogFooter>
        <Button type="button" onClick={alTerminar}>
          {terminar}
        </Button>
      </DialogFooter>
    </>
  )
}
