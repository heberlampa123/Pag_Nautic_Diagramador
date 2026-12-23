import { useState } from 'react'
import { isAxiosError } from 'axios'
import { Ban, CalendarClock, Eye, LayoutGrid, MapPin, RotateCw } from 'lucide-react'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { CabeceraFicha, GrupoDatos, IconoEnlace, TarjetaCambio } from '@/componentes/comunes/Ficha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { formatearFecha } from '@/lib/fechas'
import { EXCEPCIONAL, USUARIO } from '../estilos'
import { usePermisoExcepcional } from '../hooks'
import { DialogoOtorgarPermiso } from './DialogoOtorgarPermiso'
import { DialogoRevocarPermiso } from './DialogoRevocarPermiso'
import { EtiquetaPermiso } from './EtiquetaPermiso'

export function DetallesPermiso({ id, alCerrar }: { id: number; alCerrar: () => void }) {
  const { data: p, error } = usePermisoExcepcional(id)
  const [dialogo, setDialogo] = useState<'renovar' | 'revocar' | null>(null)
  const cerrarDialogo = () => setDialogo(null)

  return (
    <VentanaFicha
      titulo={p ? `${p.permiso.nombre}, de ${p.usuario.nombre}` : 'Permiso excepcional'}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...EXCEPCIONAL}
          titulo={p?.permiso.nombre ?? 'Permiso excepcional'}
          subtitulo={p && `Permiso excepcional de ${p.usuario.nombre}`}
          estado={p && <EtiquetaPermiso estado={p.estado} />}
          pestanas={p ? [{ id: 'resumen', texto: 'Resumen', icono: LayoutGrid }] : []}
          pestana="resumen"
          alElegir={() => {}}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            p &&
            p.estado !== 'revocado' && (
              <>
                {p.estado !== 'vencido' && (
                  <Button size="sm" variant="ghost" className="text-destructive" onClick={() => setDialogo('revocar')}>
                    <Ban /> Revocar
                  </Button>
                )}
                <Button size="sm" variant="outline" onClick={() => setDialogo('renovar')}>
                  <RotateCw /> Renovar
                </Button>
              </>
            )
          }
        />
      }
      encima={
        p && (
          <>
            <DialogoOtorgarPermiso renovando={p} abierto={dialogo === 'renovar'} alCerrar={cerrarDialogo} />
            <DialogoRevocarPermiso permiso={p} abierto={dialogo === 'revocar'} alCerrar={cerrarDialogo} />
          </>
        )
      }
    >
      {!p ? (
        <p className="text-muted-foreground">
          {!error ? 'Cargando…' : isAxiosError(error) && error.response?.status === 404 ? 'Este permiso no existe.' : 'No se pudo cargar el permiso.'}
        </p>
      ) : (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(13rem,1fr))] gap-3">
          <TarjetaCambio icono={USUARIO.icono} etiqueta="Usuario" valor={p.usuario.nombre} detalle={p.usuario.usuario}>
            <IconoEnlace texto={`Ver ${p.usuario.nombre}`} icono={Eye} enlace={<EnlaceDetalle clase="usuario" id={p.usuario.id} />} />
          </TarjetaCambio>
          <TarjetaCambio icono={MapPin} etiqueta="Dónde vale" valor={p.ambito_nombre} />
          <TarjetaCambio icono={CalendarClock} etiqueta="Periodo" valor={`${formatearFecha(p.inicia_en)} a ${formatearFecha(p.finaliza_en)}`} />
          <GrupoDatos
            titulo="Otorgamiento"
            ancho
            datos={[
              ['Otorgado por', p.otorgado_por],
              ['Motivo', p.motivo],
            ]}
          />
          {p.estado === 'revocado' && (
            <GrupoDatos
              titulo="Revocación"
              ancho
              datos={[
                ['Revocado por', p.revocado_por],
                ['Fecha', formatearFecha(p.revocado_en)],
                ['Motivo', p.motivo_revocacion],
              ]}
            />
          )}
        </div>
      )}
    </VentanaFicha>
  )
}
