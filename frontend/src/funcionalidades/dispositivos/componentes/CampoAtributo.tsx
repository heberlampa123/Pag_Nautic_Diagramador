import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import type { Atributo } from '@/funcionalidades/catalogo/tipos'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import type { ValorAtributo } from '../tipos'

const VACIO = '-'
const SI_NO = [
  { value: 'si', label: 'Sí' },
  { value: 'no', label: 'No' },
]

interface Props {
  atributo: Atributo
  valor: ValorAtributo
  alCambiar: (valor: ValorAtributo) => void
  error?: string
}

/** Campo de un atributo técnico según su tipo de dato. */
export function CampoAtributo({ atributo, valor, alCambiar, error }: Props) {
  const { clave, tipo_dato, obligatorio } = atributo
  const id = `atributo-${clave}`
  const etiqueta = obligatorio ? `${atributo.etiqueta} *` : atributo.etiqueta

  if (tipo_dato === 'lista' || tipo_dato === 'booleano') {
    const items = tipo_dato === 'booleano' ? SI_NO : (atributo.opciones ?? []).map((o) => ({ value: o, label: o }))
    const actual = typeof valor === 'boolean' ? (valor ? 'si' : 'no') : valor === null ? null : String(valor)
    return (
      <CampoSeleccion
        id={id}
        etiqueta={etiqueta}
        items={obligatorio ? items : [{ value: VACIO, label: 'Sin dato' }, ...items]}
        valor={actual}
        alCambiar={(v) => alCambiar(v === VACIO ? null : tipo_dato === 'booleano' ? v === 'si' : v)}
        error={error}
      />
    )
  }

  return (
    <CampoFormulario
      id={id}
      etiqueta={etiqueta}
      type={tipo_dato === 'fecha' ? 'date' : tipo_dato === 'texto' ? 'text' : 'number'}
      step={tipo_dato === 'numero' ? 'any' : undefined}
      value={valor === null ? '' : String(valor)}
      error={error}
      onChange={(e) => alCambiar(e.target.value || null)}
    />
  )
}
