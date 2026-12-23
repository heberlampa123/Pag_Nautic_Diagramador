import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { DialogoMarca } from '../componentes/DialogoNombre'
import { ListaPorNombre } from '../componentes/ListaPorNombre'
import { MARCA } from '../estilos'
import { useMarcas } from '../hooks'

/** Marcas de dispositivos (RF-09). */
export default function PaginaMarcas() {
  const { data, isPending, isError } = useMarcas()
  return (
    <ListaPorNombre
      clase="marca"
      estilo={MARCA}
      encabezado={(boton) => (
        <EncabezadoPagina titulo="Catálogos" descripcion="Fabricantes de los modelos.">
          {boton}
        </EncabezadoPagina>
      )}
      textos={{ registrar: 'Registrar marca', columna: 'Marca', cuenta: 'Modelos', vacio: 'No hay marcas con ese nombre.' }}
      filas={data?.map((m) => ({ ...m, cuenta: m.modelos_count ?? 0 }))}
      cargando={isPending}
      error={isError}
      Dialogo={DialogoMarca}
    />
  )
}
