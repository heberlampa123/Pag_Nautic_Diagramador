import { useState, type ComponentType, type ReactNode } from 'react'
import type { LucideIcon } from 'lucide-react'
import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import type { TonoFicha } from '@/componentes/comunes/Ficha'
import { FiltrosLista } from '@/componentes/comunes/FiltrosLista'
import { FilaLista, NombreFila, TablaLista } from '@/componentes/comunes/TablaLista'
import { Button } from '@/componentes/ui/button'
import { TableCell } from '@/componentes/ui/table'
import { useDetalle } from '@/hooks/useDetalle'
import { simple } from '@/lib/textos'
import { PestanasCatalogo } from './PestanasCatalogo'
import { VentanaDetalle } from './VentanaDetalle'

interface Props {
  clase: 'marca' | 'categoria'
  estilo: { icono: LucideIcon; tono: TonoFicha }
  /** Recibe el botón de registrar. */
  encabezado: (boton: ReactNode) => ReactNode
  textos: { registrar: string; columna: string; cuenta: string; vacio: string }
  filas?: { id: number; nombre: string; cuenta: number }[]
  cargando: boolean
  error: boolean
  Dialogo: ComponentType<{ abierto: boolean; alCerrar: () => void }>
}

/** Pantalla de marcas y de categorías: solo tienen nombre y lo que agrupan. */
export function ListaPorNombre({ clase, estilo, encabezado, textos, filas, cargando, error, Dialogo }: Props) {
  const [buscar, setBuscar] = useState('')
  const [registrando, setRegistrando] = useState(false)
  const { detalle, abrir } = useDetalle()
  const visibles = filas?.filter((x) => simple(x.nombre).includes(simple(buscar.trim())))

  return (
    <>
      {encabezado(<Button onClick={() => setRegistrando(true)}>{textos.registrar}</Button>)}
      <PestanasCatalogo />
      <FiltrosLista buscar={buscar} alBuscar={setBuscar} marcador="Nombre" hayFiltros={buscar !== ''} alLimpiar={() => setBuscar('')} />

      <TablaLista columnas={[textos.columna, textos.cuenta]} cargando={cargando} error={error} vacio={visibles?.length === 0 && textos.vacio}>
        {visibles?.map((x) => (
          <FilaLista key={x.id} abierta={detalle?.clase === clase && detalle.id === x.id} alAbrir={() => abrir(clase, x.id)}>
            <TableCell className="whitespace-normal">
              <NombreFila
                {...estilo}
                enlace={(className) => (
                  <EnlaceDetalle clase={clase} id={x.id} className={className}>
                    {x.nombre}
                  </EnlaceDetalle>
                )}
              />
            </TableCell>
            <TableCell className="tabular-nums">{x.cuenta}</TableCell>
          </FilaLista>
        ))}
      </TablaLista>

      <Dialogo abierto={registrando} alCerrar={() => setRegistrando(false)} />
      <VentanaDetalle />
    </>
  )
}
