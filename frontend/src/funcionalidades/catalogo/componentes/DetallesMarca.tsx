import { useState } from 'react'
import { Pencil, Plus } from 'lucide-react'
import { BotonEliminar } from '@/componentes/comunes/BotonEliminar'
import { CabeceraFicha } from '@/componentes/comunes/Ficha'
import { VentanaFicha } from '@/componentes/comunes/VentanaFicha'
import { Button } from '@/componentes/ui/button'
import { MARCA, MODELO } from '../estilos'
import { useEliminarMarca, useMarcas } from '../hooks'
import { DialogoModelo } from './DialogoModelo'
import { DialogoMarca } from './DialogoNombre'
import { ListaModelos } from './ListaModelos'
import type { PropsDetalles } from './VentanaDetalle'

export function DetallesMarca({ id, abierta, alCerrar }: PropsDetalles) {
  const { data, isError } = useMarcas()
  const eliminar = useEliminarMarca()
  const [dialogo, setDialogo] = useState<'editar' | 'modelo' | null>(null)
  const m = data?.find((x) => x.id === id)

  return (
    <VentanaFicha
      titulo={`Detalles de ${m?.nombre ?? 'la marca'}`}
      abierta={abierta}
      alCerrar={alCerrar}
      cabecera={
        <CabeceraFicha
          {...MARCA}
          titulo={m?.nombre ?? 'Marca'}
          subtitulo="Marca"
          pestanas={m ? [{ id: 'modelos', texto: 'Modelos', icono: MODELO, cuenta: String(m.modelos_count ?? 0) }] : []}
          pestana="modelos"
          alElegir={() => {}}
          alCerrar={alCerrar}
          textoCerrar="Cerrar (Esc)"
          accion={
            m && (
              <>
                <Button size="sm" variant="ghost" onClick={() => setDialogo('modelo')}>
                  <Plus /> Registrar modelo
                </Button>
                <Button size="sm" variant="outline" onClick={() => setDialogo('editar')}>
                  <Pencil /> Editar
                </Button>
                <BotonEliminar id={m.id} nombre={m.nombre} descripcion="Solo puede eliminarse si no tiene modelos." eliminar={eliminar} alEliminar={alCerrar} />
              </>
            )
          }
        />
      }
      encima={
        m && (
          <>
            <DialogoMarca actual={m} abierto={dialogo === 'editar'} alCerrar={() => setDialogo(null)} />
            <DialogoModelo marcaId={m.id} abierto={dialogo === 'modelo'} alCerrar={() => setDialogo(null)} />
          </>
        )
      }
    >
      {m ? (
        <ListaModelos marcaId={m.id} vacio="No tiene modelos registrados." />
      ) : (
        <p className="text-muted-foreground">{isError ? 'No se pudo cargar la marca.' : data ? 'Esta marca no existe.' : 'Cargando…'}</p>
      )}
    </VentanaFicha>
  )
}
