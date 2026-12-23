import { Check, Monitor, Moon, Sun } from 'lucide-react'
import { Button } from '@/componentes/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/componentes/ui/dropdown-menu'
import { useTema, type PreferenciaTema } from '@/app/tema'

const OPCIONES: { valor: PreferenciaTema; texto: string; icono: typeof Sun }[] = [
  { valor: 'claro', texto: 'Claro', icono: Sun },
  { valor: 'oscuro', texto: 'Oscuro', icono: Moon },
  { valor: 'sistema', texto: 'Como Windows', icono: Monitor },
]

export function SelectorTema({ className }: { className?: string }) {
  const { preferencia, tema, cambiar } = useTema()
  const Icono = tema === 'oscuro' ? Moon : Sun
  return (
    <DropdownMenu>
      <DropdownMenuTrigger render={<Button variant="ghost" size="icon" className={className} aria-label="Tema claro u oscuro" title="Tema" />}>
        <Icono />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-44">
        {OPCIONES.map(({ valor, texto, icono: I }) => (
          <DropdownMenuItem key={valor} onClick={() => cambiar(valor)}>
            <I /> {texto}
            {preferencia === valor && <Check className="ml-auto" />}
          </DropdownMenuItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  )
}
