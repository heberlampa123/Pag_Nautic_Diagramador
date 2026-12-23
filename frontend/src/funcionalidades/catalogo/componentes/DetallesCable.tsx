import { useState } from 'react'
import { LayoutGrid, Pencil } from 'lucide-react'
import { BotonEliminar } from '@/componentes/comunes/BotonEliminar'
import { CabeceraFicha, GrupoDatos } from '@/componentes/comunes/Ficha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { contar } from '@/lib/textos'
import { cable } from '../estilos'
import { useEliminarTipoCable, useTiposCable } from '../hooks'
import { MEDIOS_CABLE } from '../tipos'
import { DialogoTipoCable } from './DialogoTipoCable'
import type { PropsDetalles } from './VentanaDetalle'

export function DetallesCable({ id, abierta, alCerrar }: PropsDetalles) {
  const { data, isError } = useTiposCable()
  const eliminar = useEliminarTipoCable()
  const [editando, setEditando] = useState(false)
  const t = data?.find((x) => x.id === id)

  return (
    <VentanaFicha
      titulo={`Detalles de ${t?.nombre ?? 'tipo de cable'}`}
      abierta={abierta}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...cable(t?.medio ?? 'cobre')}
          titulo={t?.nombre ?? 'Tipo de cable'}
          subtitulo={t && `Tipo de cable · ${MEDIOS_CABLE[t.medio]}`}
          pestanas={t ? [{ id: 'resumen', texto: 'Resumen', icono: LayoutGrid }] : []}
          pestana="resumen"
          alElegir={() => {}}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            t && (
              <>
                <Button size="sm" variant="outline" onClick={() => setEditando(true)}>
                  <Pencil /> Editar
                </Button>
                <BotonEliminar id={t.id} nombre={t.nombre} descripcion="Solo puede eliminarse si ninguna conexión lo usa." eliminar={eliminar} alEliminar={alCerrar} />
              </>
            )
          }
        />
      }
      encima={t && <DialogoTipoCable tipo={t} abierto={editando} alCerrar={() => setEditando(false)} />}
    >
      {t ? (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] items-start gap-3">
          <GrupoDatos
            titulo="Datos"
            datos={[
              ['Nombre', t.nombre],
              ['Medio', MEDIOS_CABLE[t.medio]],
              ['Lo usan', contar(t.conexiones_count ?? 0, 'conexión', 'conexiones')],
            ]}
          />
          {t.categorias.length > 0 && (
            <GrupoDatos titulo="Categorías" datos={t.categorias.map((c) => [c.nombre, contar(c.conexiones_count ?? 0, 'conexión', 'conexiones')])} />
          )}
        </div>
      ) : (
        <p className="text-muted-foreground">{isError ? 'No se pudo cargar el tipo de cable.' : data ? 'Este tipo de cable no existe.' : 'Cargando…'}</p>
      )}
    </VentanaFicha>
  )
}
