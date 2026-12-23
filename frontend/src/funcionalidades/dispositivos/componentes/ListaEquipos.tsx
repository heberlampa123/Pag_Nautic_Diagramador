import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'
import { iconoDeTipo, tonoDeTipo } from '@/funcionalidades/catalogo/iconos'
import { lineasUbicacion } from '../textos'
import type { Dispositivo } from '../tipos'
import { EnlaceFicha } from './EnlaceFicha'
import { EtiquetaEstado } from './EtiquetaEstado'

interface Props {
  equipos?: Dispositivo[]
  cargando: boolean
  error: boolean
  vacio: string
}

/** Equipos dentro de una ventana de detalles (de un custodio, de un grupo del reporte…); cada uno abre su ficha. */
export function ListaEquipos({ equipos = [], cargando, error, vacio }: Props) {
  return (
    <ListaFicha cargando={cargando} error={error} vacio={vacio} mostrados={equipos.length}>
      {equipos.map((d) => (
        <FilaFicha
          key={d.id}
          icono={iconoDeTipo(d.tipo.icono)}
          tono={tonoDeTipo(d.tipo.icono)}
          nombre={d.nombre}
          detalle={`${d.tipo.nombre} · ${d.ubicacion ? lineasUbicacion(d.ubicacion.nombre)[0] : 'Por ubicar'}`}
          estado={<EtiquetaEstado estado={d.estado} />}
          enlace={(className, contenido) => (
            <EnlaceFicha id={d.id} className={className}>
              {contenido}
            </EnlaceFicha>
          )}
        />
      ))}
    </ListaFicha>
  )
}
