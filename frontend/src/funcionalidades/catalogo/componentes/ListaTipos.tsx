import { EnlaceDetalle } from '@/componentes/comunes/EnlaceDetalle'
import { FilaFicha, ListaFicha } from '@/componentes/comunes/ListaFicha'
import { contar } from '@/lib/textos'
import { useTipos } from '../hooks'
import { iconoDeTipo, tonoDeTipo } from '../iconos'

export function ListaTipos({ categoriaId }: { categoriaId: number }) {
  const { data, isPending, isError } = useTipos(categoriaId)
  return (
    <ListaFicha cargando={isPending} error={isError} vacio="No tiene tipos de dispositivo." mostrados={data?.length ?? 0}>
      {data?.map((t) => (
        <FilaFicha
          key={t.id}
          icono={iconoDeTipo(t.icono)}
          tono={tonoDeTipo(t.icono)}
          nombre={t.nombre}
          estado={<span className="text-xs text-muted-foreground">{contar(t.modelos_count ?? 0, 'modelo', 'modelos')}</span>}
          enlace={(className, contenido) => (
            <EnlaceDetalle clase="tipo" id={t.id} className={className}>
              {contenido}
            </EnlaceDetalle>
          )}
        />
      ))}
    </ListaFicha>
  )
}
