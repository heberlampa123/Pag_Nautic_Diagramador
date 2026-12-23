import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { useLugares } from '../hooks'
import type { Lugar } from '../tipos'

const SOTANOS = 5
const PISOS_MINIMOS = 20

/** Nombre del piso según su nivel: Sótano (-1), Sótano 2 (-2), Planta baja (0), Piso 1 (1)… */
const nombrePiso = (nivel: number) => (nivel === 0 ? 'Planta baja' : nivel > 0 ? `Piso ${nivel}` : nivel === -1 ? 'Sótano' : `Sótano ${-nivel}`)

const simple = (texto: string) =>
  texto
    .normalize('NFD')
    .replace(/\p{M}/gu, '')
    .trim()
    .toLowerCase()

/** Lo elegido en el formulario; null: lo propuesto. `otro`: nombre escrito (mezanine, terraza…) con su nivel. */
interface EleccionPiso {
  nivel: string | null
  otro: boolean | null
  nombre: string | null
}

export const PISO_PROPUESTO: EleccionPiso = { nivel: null, otro: null, nombre: null }

/**
 * Pisos que puede tener un edificio, sin los que ya existen. Sin elección propone el siguiente hacia arriba.
 * `actual`: el piso que se edita; conserva su lugar en la lista y, si tiene un nombre especial, se muestra para escribirlo.
 */
export function usePisoElegido(edificioId: number, elegido: EleccionPiso, habilitado: boolean, actual?: Lugar | null) {
  const { data, isPlaceholderData } = useLugares({ nivel: 'edificio', id: edificioId }, true, habilitado && edificioId > 0)
  const existentes = isPlaceholderData ? undefined : data
  const ocupados = new Map((existentes ?? []).filter((p) => p.id !== actual?.id).map((p) => [p.nivel_piso!, p]))
  const niveles = [...(existentes ?? []).map((p) => p.nivel_piso!), ...(actual ? [actual.nivel_piso!] : [])]
  // El siguiente sobre el más alto vigente, saltando los dados de baja.
  let siguiente = Math.max(-1, ...(existentes ?? []).filter((p) => !p.dado_de_baja).map((p) => p.nivel_piso!)) + 1
  while (ocupados.has(siguiente)) siguiente++
  const desde = Math.min(-SOTANOS, ...niveles)
  const hasta = Math.max(PISOS_MINIMOS, ...niveles.map((n) => n + 10))

  const especial = !!actual && simple(actual.nombre) !== simple(nombrePiso(actual.nivel_piso!))
  const otro = elegido.otro ?? especial
  const opciones = Array.from({ length: hasta - desde + 1 }, (_, i) => desde + i)
    .filter((n) => !ocupados.has(n) || ocupados.get(n)!.dado_de_baja)
    .map((n) => ({
      value: String(n),
      label: `${otro ? `Nivel ${n} (altura de ${nombrePiso(n)})` : nombrePiso(n)}${ocupados.has(n) ? ' (dado de baja)' : ''}`,
    }))

  const valor = elegido.nivel ?? (actual ? String(actual.nivel_piso) : existentes ? String(siguiente) : null)
  const nombre = elegido.nombre ?? (especial ? actual.nombre : '')
  return {
    opciones,
    valor,
    otro,
    nombre,
    datos: valor === null ? null : { nombre: otro ? nombre.trim() : nombrePiso(Number(valor)), nivel: Number(valor) },
  }
}

/** Lista de pisos: al elegir uno, su nombre y su nivel quedan puestos. Con «Otro nombre» se escribe y se elige su nivel. */
export function CampoPiso({
  id,
  etiqueta,
  piso,
  alCambiar,
  errorNombre,
  errorNivel,
}: {
  id: string
  etiqueta: string
  piso: ReturnType<typeof usePisoElegido>
  alCambiar: (cambio: Partial<EleccionPiso>) => void
  errorNombre?: string
  errorNivel?: string
}) {
  return (
    <div className="grid gap-3">
      {piso.otro && (
        <CampoFormulario
          id={`${id}-nombre`}
          etiqueta="Nombre del piso"
          placeholder="Ej.: Mezanine, Terraza"
          maxLength={100}
          autoFocus
          value={piso.nombre}
          error={errorNombre}
          onChange={(e) => alCambiar({ nombre: e.target.value })}
        />
      )}
      <div className="grid gap-1.5">
        <CampoSeleccion
          // La lista cambia de textos: se vuelve a montar para mostrar el que corresponde.
          key={piso.otro ? 'nivel' : 'piso'}
          id={id}
          etiqueta={piso.otro ? 'Nivel' : etiqueta}
          items={piso.opciones}
          valor={piso.valor}
          alCambiar={(nivel) => alCambiar({ nivel })}
          deshabilitado={!piso.datos}
          error={piso.otro ? errorNivel : (errorNivel ?? errorNombre)}
        />
        <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
          <span>{piso.datos && !piso.otro && `Nivel ${piso.datos.nivel}`}</span>
          <Button type="button" variant="link" size="xs" className="px-0" onClick={() => alCambiar({ otro: !piso.otro })}>
            {piso.otro ? 'Elegir de la lista' : 'Otro nombre'}
          </Button>
        </div>
      </div>
    </div>
  )
}
