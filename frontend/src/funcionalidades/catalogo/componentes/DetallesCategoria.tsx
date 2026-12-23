import { useState } from 'react'
import { Pencil, Plus } from 'lucide-react'
import { BotonEliminar } from '@/componentes/comunes/BotonEliminar'
import { CabeceraFicha } from '@/componentes/comunes/Ficha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { CATEGORIA, TIPO } from '../estilos'
import { useCategorias, useEliminarCategoria } from '../hooks'
import { DialogoCategoria } from './DialogoNombre'
import { DialogoTipo } from './DialogoTipo'
import { ListaTipos } from './ListaTipos'
import type { PropsDetalles } from './VentanaDetalle'

export function DetallesCategoria({ id, abierta, alCerrar }: PropsDetalles) {
  const { data, isError } = useCategorias()
  const eliminar = useEliminarCategoria()
  const [dialogo, setDialogo] = useState<'editar' | 'tipo' | null>(null)
  const c = data?.find((x) => x.id === id)

  return (
    <VentanaFicha
      titulo={`Detalles de ${c?.nombre ?? 'la categoría'}`}
      abierta={abierta}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...CATEGORIA}
          titulo={c?.nombre ?? 'Categoría'}
          subtitulo="Categoría de dispositivos"
          pestanas={c ? [{ id: 'tipos', texto: 'Tipos', icono: TIPO, cuenta: String(c.tipos_count ?? 0) }] : []}
          pestana="tipos"
          alElegir={() => {}}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            c && (
              <>
                <Button size="sm" variant="ghost" onClick={() => setDialogo('tipo')}>
                  <Plus /> Registrar tipo
                </Button>
                <Button size="sm" variant="outline" onClick={() => setDialogo('editar')}>
                  <Pencil /> Editar
                </Button>
                <BotonEliminar id={c.id} nombre={c.nombre} descripcion="Solo puede eliminarse si no tiene tipos de dispositivo." eliminar={eliminar} alEliminar={alCerrar} />
              </>
            )
          }
        />
      }
      encima={
        c && (
          <>
            <DialogoCategoria actual={c} abierto={dialogo === 'editar'} alCerrar={() => setDialogo(null)} />
            <DialogoTipo categoriaId={c.id} abierto={dialogo === 'tipo'} alCerrar={() => setDialogo(null)} />
          </>
        )
      }
    >
      {c ? (
        <ListaTipos categoriaId={c.id} />
      ) : (
        <p className="text-muted-foreground">{isError ? 'No se pudo cargar la categoría.' : data ? 'Esta categoría no existe.' : 'Cargando…'}</p>
      )}
    </VentanaFicha>
  )
}
