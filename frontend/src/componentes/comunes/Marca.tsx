import logo from '@/assets/logo.png'
import { cn } from '@/lib/utils'

/** Logotipo: un nodo central enlazado a tres equipos, en los colores de la UTIC. El ícono de la pestaña es el mismo (public/favicon.png). */
const Logo = ({ className }: { className?: string }) => (
  <img src={logo} alt="" width={36} height={36} draggable={false} className={cn('size-9 shrink-0 select-none', className)} />
)

/**
 * Logotipo con el nombre del sistema: NA (nodos y activos) + UTIC, por eso UTIC va en otro color.
 * Con fondo="tema" sigue el modo claro u oscuro; el menú y la portada son siempre oscuros.
 */
export function Marca({ contraida = false, fondo = 'oscuro', className }: { contraida?: boolean; fondo?: 'oscuro' | 'tema'; className?: string }) {
  return (
    <span className={cn('flex items-center gap-2.5', className)}>
      <Logo />
      {!contraida && (
        <span className="leading-tight">
          <span className="block text-base font-bold tracking-wide">
            NA<span className={fondo === 'tema' ? 'text-sky-600 dark:text-sky-400' : 'text-sky-400'}>UTIC</span>
          </span>
          <span className="block text-[11px] opacity-60">Nodos y Activos de la UTIC</span>
        </span>
      )}
    </span>
  )
}
