import { useBlocker } from 'react-router-dom'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/componentes/ui/alert-dialog'

interface Props {
  conCambios: boolean
  conflicto: boolean
  guardando: boolean
  alUsarElOtro: () => void
  alGuardarElMio: () => void
  alSeguir: () => void
}

/** Que un dibujo a medias no se pierda: al salir de la página o si otro usuario guardó el suyo antes. */
export function AvisoDibujo({ conCambios, conflicto, guardando, alUsarElOtro, alGuardarElMio, alSeguir }: Props) {
  const salida = useBlocker(({ currentLocation, nextLocation }) => conCambios && currentLocation.pathname !== nextLocation.pathname)

  return (
    <>
      <AlertDialog open={salida.state === 'blocked'} onOpenChange={(v) => !v && salida.state === 'blocked' && salida.reset()}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Salir sin guardar el plano</AlertDialogTitle>
            <AlertDialogDescription>Los cambios del plano desde la última vez que guardó se pierden.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Seguir editando</AlertDialogCancel>
            <AlertDialogAction variant="destructive" onClick={() => salida.state === 'blocked' && salida.proceed()}>
              Salir sin guardar
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <AlertDialog open={conflicto} onOpenChange={(v) => !v && alSeguir()}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Otro usuario guardó este plano</AlertDialogTitle>
            <AlertDialogDescription>Lo guardó mientras usted lo editaba. Solo puede quedar uno: el suyo reemplaza al otro, o se descarta.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Seguir editando</AlertDialogCancel>
            <AlertDialogAction variant="outline" disabled={guardando} onClick={alUsarElOtro}>
              Usar el del otro usuario
            </AlertDialogAction>
            <AlertDialogAction disabled={guardando} onClick={alGuardarElMio}>
              Guardar el mío
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}
