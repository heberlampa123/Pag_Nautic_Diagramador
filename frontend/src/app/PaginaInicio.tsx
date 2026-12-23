import { useState } from 'react'
import { Horizonte } from '@/funcionalidades/consultas/componentes/Horizonte'
import { PanelSwitch } from '@/funcionalidades/consultas/componentes/PanelSwitch'
import { NecesitaAtencion, TiposDeEquipo, UltimosMovimientos } from '@/funcionalidades/consultas/componentes/TarjetasInicio'
import { useInicio } from '@/funcionalidades/consultas/inicio'
import { describirAmbito, useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { useSesion } from '@/funcionalidades/seguridad/hooks/useSesion'

function saludo(ahora: Date) {
  const h = ahora.getHours()
  return h < 12 ? 'Buenos días' : h < 19 ? 'Buenas tardes' : 'Buenas noches'
}

/** Inicio: la universidad de un vistazo, sus indicadores y lo último que pasó en la red (RF-43). */
export default function PaginaInicio() {
  const { usuario } = useSesion()
  const veInventario = useTienePermiso()(['consultas.ver', 'consultas.institucion'])
  const { data, isError } = useInicio(veInventario)
  // La hora se toma una vez al abrir el inicio.
  const [ahora] = useState(() => new Date())
  const fecha = ahora.toLocaleDateString('es-BO', { weekday: 'long', day: 'numeric', month: 'long' })
  const roles = usuario?.roles ?? []

  return (
    <div className="mx-auto grid max-w-7xl grid-cols-[minmax(0,1fr)] gap-4">
      <Horizonte edificios={veInventario && !isError ? data?.edificios : []} ahora={ahora}>
        <p className="text-sm text-white/75 first-letter:uppercase">{fecha}</p>
        <h2 className="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">
          {saludo(ahora)}, {usuario?.nombre.split(' ')[0]}
        </h2>
        {data && (
          <p className="mt-1.5 text-sm text-white/85">
            {data.equipos.total} equipos registrados · {data.edificios.length} {data.edificios.length === 1 ? 'edificio' : 'edificios'}
          </p>
        )}
        <p className="mt-1 text-xs text-white/60">
          {roles.length
            ? roles.map((r) => `${r.rol} (${describirAmbito(r)})`).join(' · ')
            : 'No tiene roles asignados. Solicite acceso al administrador del sistema.'}
        </p>
      </Horizonte>

      {isError && <p className="rounded-xl border border-dashed p-4 text-sm text-destructive">No se pudo cargar el resumen de la red.</p>}
      {veInventario && !isError && <PanelSwitch resumen={data} />}
      {data && (
        <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
          <UltimosMovimientos movimientos={data.movimientos} ahora={ahora} />
          <NecesitaAtencion resumen={data} />
          <TiposDeEquipo tipos={data.tipos} />
        </div>
      )}
    </div>
  )
}
