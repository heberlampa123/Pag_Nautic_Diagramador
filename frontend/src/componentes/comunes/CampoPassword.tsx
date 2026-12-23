import { useState, type ComponentProps } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import { Input } from '@/componentes/ui/input'
import { cn } from 'cn'

/** Contraseña con botón para verla u ocultarla, igual en todos los navegadores. */
export function CampoPassword({ className, disabled, ...props }: Omit<ComponentProps<'input'>, 'type'>) {
  const [visible, setVisible] = useState(false)
  const Icono = visible ? EyeOff : Eye
  const accion = visible ? 'Ocultar contraseña' : 'Ver contraseña'

  return (
    <div className="relative">
      <Input {...props} type={visible ? 'text' : 'password'} disabled={disabled} className={cn('pr-9', className)} />
      <button
        type="button"
        aria-label={accion}
        title={accion}
        disabled={disabled}
        // El cursor se queda en el campo al presionar el ojo.
        onMouseDown={(e) => e.preventDefault()}
        onClick={() => setVisible((v) => !v)}
        className="absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-r-lg text-muted-foreground outline-none hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/50 disabled:opacity-50"
      >
        <Icono className="size-4" aria-hidden />
      </button>
    </div>
  )
}
