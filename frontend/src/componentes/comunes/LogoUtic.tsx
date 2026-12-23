import utic from '@/assets/utic.png'
import uticOscuro from '@/assets/utic-oscuro.png'
import { cn } from '@/lib/utils'

/**
 * Logo institucional de la UTIC. Sobre fondo oscuro (menú lateral, portada) el azul marino pasa a blanco;
 * con fondo="tema" sigue el modo claro u oscuro.
 */
export function LogoUtic({ fondo, className }: { fondo: 'oscuro' | 'tema'; className?: string }) {
  const clases = cn('h-8 w-auto select-none', className)
  if (fondo === 'oscuro') return <img src={uticOscuro} alt="UTIC" className={clases} draggable={false} />
  return (
    <>
      <img src={utic} alt="UTIC" className={cn(clases, 'dark:hidden')} draggable={false} />
      <img src={uticOscuro} alt="UTIC" className={cn(clases, 'hidden dark:block')} draggable={false} />
    </>
  )
}
