import type { FormEvent, ReactNode } from 'react'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'

interface PropsDialogo {
  abierto: boolean
  alCerrar: () => void
  /** Para formularios largos: más ancha y con el contenido desplazable. */
  ancha?: boolean
  children: ReactNode
}

/** Ventana con un `Formulario`. Un clic fuera no la cierra (se perdería lo escrito) y al abrir parte de los datos guardados. */
export function DialogoFormulario({ abierto, alCerrar, ancha, children }: PropsDialogo) {
  return (
    <Dialog open={abierto} onOpenChange={(a) => !a && alCerrar()} disablePointerDismissal>
      <DialogContent className={ancha ? 'max-h-[90vh] grid-rows-[auto_minmax(0,1fr)_auto] sm:max-w-3xl' : undefined}>{abierto && children}</DialogContent>
    </Dialog>
  )
}

interface PropsFormulario {
  id: string
  titulo: string
  descripcion?: ReactNode
  enviar: string
  deshabilitado?: boolean
  peligroso?: boolean
  /** Error que no es de un campo. */
  error?: string | null
  alEnviar: () => void
  alCerrar: () => void
  children: ReactNode
}

export function Formulario({ id, titulo, descripcion, enviar, deshabilitado, peligroso, error, alEnviar, alCerrar, children }: PropsFormulario) {
  function alEnviarFormulario(evento: FormEvent) {
    evento.preventDefault()
    alEnviar()
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>{titulo}</DialogTitle>
        {descripcion && <DialogDescription>{descripcion}</DialogDescription>}
      </DialogHeader>
      <form id={id} onSubmit={alEnviarFormulario} className="-mx-4 grid auto-rows-max content-start gap-3 overflow-y-auto px-4 py-1" noValidate>
        {children}
        {error && <p className="text-sm text-destructive">{error}</p>}
      </form>
      <DialogFooter>
        <Button type="button" variant="outline" onClick={alCerrar}>
          Cancelar
        </Button>
        <Button type="submit" form={id} variant={peligroso ? 'destructive' : 'default'} disabled={deshabilitado}>
          {enviar}
        </Button>
      </DialogFooter>
    </>
  )
}
