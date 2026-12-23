import { isAxiosError } from 'axios'
import { ArrowRight, CalendarClock, ListChecks, Monitor, Router, UserRound } from 'lucide-react'
import { CabeceraFicha, TarjetaCambio } from '@/componentes/comunes/Ficha'
import { Pildora } from '@/componentes/comunes/Pildora'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { useFicha } from '@/funcionalidades/dispositivos/ficha'
import { formatearFecha } from '@/lib/fechas'
import { aspecto, tonoAccion } from '../estilos'
import { useRegistro } from '../hooks'
import type { DetalleRegistro } from '../tipos'

/** Un registro completo: quién, cuándo, desde dónde y cada dato antes y después. Solo se consulta. */
export function VentanaRegistro({ id, alCerrar }: { id: number; alCerrar: () => void }) {
  const { data: r, error } = useRegistro(id)
  const { fichaId, abrir } = useFicha()
  const cerrado = { icono: ListChecks, tono: tonoDeTipo('rack') }

  return (
    <VentanaFicha
      titulo={r ? `${r.accion}: ${r.elemento}` : 'Registro de auditoría'}
      abierta={!fichaId}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...(r ? aspecto(r) : cerrado)}
          titulo={r?.elemento ?? 'Registro'}
          subtitulo={r?.tipo}
          estado={r && <Pildora tono={tonoAccion(r.evento)}>{r.accion}</Pildora>}
          pestanas={r ? [{ id: 'detalle', texto: 'Detalle', icono: ListChecks, cuenta: r.cambios.length ? String(r.cambios.length) : undefined }] : []}
          pestana="detalle"
          alElegir={() => {}}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
        />
      }
    >
      {!r ? (
        <p className="text-muted-foreground">
          {!error ? 'Cargando…' : isAxiosError(error) && error.response?.status === 404 ? 'Este registro no existe o no puede verlo.' : 'No se pudo cargar el registro.'}
        </p>
      ) : (
        <div className="grid gap-3">
          <div className="grid grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] gap-3">
            <TarjetaCambio icono={UserRound} etiqueta="Quién" valor={r.usuario ?? 'Sistema'} />
            <TarjetaCambio icono={CalendarClock} etiqueta="Cuándo" valor={formatearFecha(r.ocurrido_en)} />
            {r.origen && <TarjetaCambio icono={Monitor} etiqueta="Desde" valor={r.origen.ip ?? 'El servidor'} detalle={r.origen.navegador ?? undefined} />}
            {r.dispositivo_id && (
              <TarjetaCambio
                icono={Router}
                etiqueta="Equipo"
                valor="Como está hoy"
                accion={{ texto: 'Ver detalles', nombre: 'Ver los detalles del equipo', alPresionar: () => abrir(r.dispositivo_id!) }}
              />
            )}
          </div>
          <Cambios registro={r} />
        </div>
      )}
    </VentanaFicha>
  )
}

/** Al modificar, cada dato antes y después; al crear o eliminar, los datos que tenía. */
function Cambios({ registro: { cambios, evento } }: { registro: DetalleRegistro }) {
  if (cambios.length === 0) return <p className="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">Esta acción no cambió ningún dato.</p>
  const compara = evento === 'actualizado' || evento === 'permisos_actualizados'
  return (
    <section className="rounded-xl border bg-card p-3 shadow-xs">
      <h3 className="mb-1.5 text-sm font-semibold">{compara ? 'Qué cambió' : evento === 'eliminado' ? 'Datos que tenía' : 'Datos'}</h3>
      <dl className="divide-y text-sm">
        {cambios.map((c) => (
          <div key={c.campo} className="grid gap-x-4 gap-y-1 py-2 sm:grid-cols-[11rem_1fr]">
            <dt className="text-muted-foreground">{c.campo}</dt>
            <dd className="flex min-w-0 flex-wrap items-center gap-2 break-words">
              {compara ? (
                <>
                  <span className={c.antes === null ? 'text-muted-foreground italic' : 'rounded bg-red-500/10 px-1.5 text-red-700 dark:text-red-300'}>{c.antes ?? 'vacío'}</span>
                  <ArrowRight className="size-3.5 shrink-0 text-muted-foreground" aria-label="pasó a" />
                  <span className={c.despues === null ? 'text-muted-foreground italic' : 'rounded bg-emerald-500/10 px-1.5 text-emerald-700 dark:text-emerald-300'}>
                    {c.despues ?? 'vacío'}
                  </span>
                </>
              ) : (
                (c.despues ?? c.antes)
              )}
            </dd>
          </div>
        ))}
      </dl>
    </section>
  )
}
