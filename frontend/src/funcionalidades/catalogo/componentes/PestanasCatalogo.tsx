import { Cable } from 'lucide-react'
import { PestanasPagina } from '@/componentes/comunes/PestanasPagina'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { CATEGORIA, MARCA, MODELO, NOMENCLATURA, REVISION, TIPO } from '../estilos'
import { useModelos } from '../hooks'

const PESTANAS = [
  { ruta: '/catalogo', texto: 'Tipos', icono: TIPO },
  { ruta: '/catalogo/modelos', texto: 'Modelos', icono: MODELO },
  { ruta: '/catalogo/marcas', texto: 'Marcas', icono: MARCA.icono },
  { ruta: '/catalogo/categorias', texto: 'Categorías', icono: CATEGORIA.icono },
  { ruta: '/catalogo/tipos-cable', texto: 'Tipos de cable', icono: Cable },
  { ruta: '/catalogo/nomenclatura', texto: 'Nomenclatura', icono: NOMENCLATURA },
]

/** Las listas del catálogo; «Por revisar» muestra cuántos modelos esperan. */
export function PestanasCatalogo() {
  const tienePermiso = useTienePermiso()
  const revisa = tienePermiso('modelos.validar')
  const { data } = useModelos({ buscar: '', marca_id: null, tipo_id: null, page: 1, por_revisar: true }, revisa)
  return (
    <PestanasPagina
      nombre="Catálogos"
      pestanas={[
        ...(tienePermiso('catalogo.gestionar') ? PESTANAS : []),
        ...(revisa ? [{ ruta: '/catalogo/revision', texto: 'Por revisar', icono: REVISION, cuenta: data?.meta.total }] : []),
      ]}
    />
  )
}
