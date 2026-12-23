import { toast } from 'sonner'
import { BotonEstado } from '@/componentes/comunes/BotonEstado'
import { Pildora } from '@/componentes/comunes/Pildora'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { useEstadoCustodio, useEstadoUnidad } from '../hooks'

type Clase = 'unidad' | 'custodio'

const TEXTOS = {
  unidad: {
    activo: 'Activa',
    inactivo: 'Inactiva',
    activar: 'Volverá a elegirse para custodios y ambientes.',
    desactivar: 'Conserva su historial. Antes deben quedar sin subunidades, custodios ni ambientes activos.',
  },
  custodio: {
    activo: 'Activo',
    inactivo: 'Inactivo',
    activar: 'Volverá a elegirse como custodio de dispositivos.',
    desactivar: 'Conserva su historial y ya no se elige como custodio. Antes sus equipos deben pasar a otro custodio.',
  },
}

export const EtiquetaActivo = ({ clase, activo }: { clase: Clase; activo: boolean }) => (
  <Pildora tono={activo ? 'verde' : 'gris'}>{TEXTOS[clase][activo ? 'activo' : 'inactivo']}</Pildora>
)

/** Estado junto al nombre: se presiona para activar o desactivar, como el estado de un equipo. */
export function EstadoActivo({ clase, id, nombre, activo }: { clase: Clase; id: number; nombre: string; activo: boolean }) {
  const unidad = useEstadoUnidad()
  const custodio = useEstadoCustodio()
  const cambio = clase === 'unidad' ? unidad : custodio
  const verbo = activo ? 'Desactivar' : 'Activar'
  const textos = TEXTOS[clase]

  return (
    <BotonEstado
      estado={activo ? textos.activo : textos.inactivo}
      verbo={verbo}
      nombre={nombre}
      descripcion={activo ? textos.desactivar : textos.activar}
      peligroso={activo}
      deshabilitado={cambio.isPending}
      alConfirmar={() =>
        cambio.mutate(
          { id, activar: !activo },
          {
            onSuccess: () => toast.success(`«${nombre}»: ${(activo ? textos.inactivo : textos.activo).toLowerCase()}.`),
            onError: (e) => toast.error(mensajeError(e)),
          },
        )
      }
    >
      <EtiquetaActivo clase={clase} activo={activo} />
    </BotonEstado>
  )
}
