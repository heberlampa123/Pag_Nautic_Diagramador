import type { ReactNode } from 'react'
import { cn } from '@/lib/utils'

const TONOS = {
  verde: { fondo: 'bg-emerald-500/10 text-emerald-700 ring-emerald-600/20 dark:text-emerald-300', led: 'bg-emerald-500' },
  violeta: { fondo: 'bg-violet-500/10 text-violet-700 ring-violet-600/20 dark:text-violet-300', led: 'bg-violet-500' },
  ambar: { fondo: 'bg-amber-500/10 text-amber-700 ring-amber-600/25 dark:text-amber-300', led: 'bg-amber-500' },
  rojo: { fondo: 'bg-red-500/10 text-red-700 ring-red-600/20 dark:text-red-300', led: 'bg-red-500' },
  azul: { fondo: 'bg-blue-500/10 text-blue-700 ring-blue-600/20 dark:text-blue-300', led: 'bg-blue-500' },
  cian: { fondo: 'bg-cyan-500/10 text-cyan-700 ring-cyan-600/20 dark:text-cyan-300', led: 'bg-cyan-500' },
  naranja: { fondo: 'bg-orange-500/10 text-orange-700 ring-orange-600/20 dark:text-orange-300', led: 'bg-orange-500' },
  rosa: { fondo: 'bg-pink-500/10 text-pink-700 ring-pink-600/20 dark:text-pink-300', led: 'bg-pink-500' },
  gris: { fondo: 'bg-muted text-muted-foreground ring-border', led: 'bg-muted-foreground/50' },
}

export type TonoPildora = keyof typeof TONOS

export function Pildora({ tono, children }: { tono: TonoPildora; children: ReactNode }) {
  return (
    <span className={cn('inline-flex h-5 w-fit items-center gap-1.5 rounded-full px-2 text-xs font-medium whitespace-nowrap ring-1 ring-inset', TONOS[tono].fondo)}>
      <span className={cn('size-1.5 rounded-full', TONOS[tono].led)} aria-hidden />
      {children}
    </span>
  )
}
