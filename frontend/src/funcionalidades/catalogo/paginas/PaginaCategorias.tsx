import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { DialogoCategoria } from '../componentes/DialogoNombre'
import { ListaPorNombre } from '../componentes/ListaPorNombre'
import { CATEGORIA } from '../estilos'
import { useCategorias } from '../hooks'

/** Categorías de dispositivo (RF-08). */
export default function PaginaCategorias() {
  const { data, isPending, isError } = useCategorias()
  return (
    <ListaPorNombre
      clase="categoria"
      estilo={CATEGORIA}
      encabezado={(boton) => (
        <EncabezadoPagina titulo="Catálogos" descripcion="Las categorías agrupan los tipos de dispositivo.">
          {boton}
        </EncabezadoPagina>
      )}
      textos={{ registrar: 'Registrar categoría', columna: 'Categoría', cuenta: 'Tipos', vacio: 'No hay categorías con ese nombre.' }}
      filas={data?.map((c) => ({ ...c, cuenta: c.tipos_count ?? 0 }))}
      cargando={isPending}
      error={isError}
      Dialogo={DialogoCategoria}
    />
  )
}
