import { lazy, Suspense, useState } from 'react'
import { Outlet } from 'react-router-dom'
import { VentanaAtajos } from '@/componentes/comunes/VentanaAtajos'
import { Sheet, SheetContent, SheetTitle } from '@/componentes/ui/sheet'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { GENERAL, useAtajos } from '@/hooks/useAtajos'
import { BarraLateral } from './BarraLateral'
import { Cabecera } from './Cabecera'

const DialogoDetalles = lazy(() => import('@/funcionalidades/dispositivos/componentes/DialogoDetalles'))

const CONTRAIDO = 'nautic:menu-contraido'

/** Mientras llega la pantalla: un indicador discreto en vez de la página en blanco. */
function Cargando() {
  return (
    <div className="flex items-center gap-2 py-10 text-sm text-muted-foreground" role="status">
      <span className="size-4 animate-spin rounded-full border-2 border-primary/30 border-t-primary" /> Cargando…
    </div>
  )
}

export function DisenoPrincipal() {
  const { fichaId, cerrar } = useFicha()
  const tienePermiso = useTienePermiso()
  const [menuAbierto, setMenuAbierto] = useState(false)
  // El menú principal se contrae a una franja de íconos para ampliar los diagramas; se recuerda entre sesiones.
  const [contraido, setContraido] = useState(() => localStorage.getItem(CONTRAIDO) === '1')
  const alternar = () =>
    setContraido((c) => {
      localStorage.setItem(CONTRAIDO, c ? '0' : '1')
      return !c
    })
  const [verAtajos, setVerAtajos] = useState(false)
  useAtajos(GENERAL, [
    { teclas: 'Ctrl+B', texto: 'Contraer o expandir el menú', accion: alternar, enCampos: true },
    { teclas: '?', texto: 'Ver estos atajos', accion: () => setVerAtajos(true) },
  ])

  return (
    <div className="flex min-h-screen">
      <aside className={`hidden shrink-0 bg-sidebar transition-[width] duration-200 lg:block ${contraido ? 'w-16' : 'w-64'}`}>
        <div className="sticky top-0 h-screen">
          <BarraLateral contraido={contraido} alAlternar={alternar} />
        </div>
      </aside>

      <Sheet open={menuAbierto} onOpenChange={setMenuAbierto}>
        <SheetContent side="left" className="w-64 border-0 p-0" showCloseButton={false}>
          <SheetTitle className="sr-only">Menú principal</SheetTitle>
          <BarraLateral alNavegar={() => setMenuAbierto(false)} />
        </SheetContent>
      </Sheet>

      <div className="flex min-w-0 flex-1 flex-col">
        <Cabecera alAbrirMenu={() => setMenuAbierto(true)} alVerAtajos={() => setVerAtajos(true)} />
        <main className="flex-1 p-4 lg:p-6">
          <Suspense fallback={<Cargando />}>
            <Outlet />
          </Suspense>
        </main>
      </div>

      <VentanaAtajos abierta={verAtajos} alCambiar={setVerAtajos} />

      {/* Los detalles de un equipo se abren sobre cualquier pantalla, sin salir de ella. */}
      {fichaId && tienePermiso(['consultas.ver', 'consultas.institucion']) && (
        <Suspense fallback={null}>
          <DialogoDetalles id={fichaId} alCerrar={cerrar} />
        </Suspense>
      )}
    </div>
  )
}
