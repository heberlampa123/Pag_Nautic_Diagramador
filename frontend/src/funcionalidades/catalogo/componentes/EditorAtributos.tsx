import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { TIPOS_DATO, type Atributo, type TipoDato } from '../tipos'

/** Atributo en edición: las opciones se escriben separadas por comas. */
export interface AtributoEnEdicion {
  /** Identifica la fila mientras se edita. */
  fila: string
  id?: number
  etiqueta: string
  tipo_dato: TipoDato
  obligatorio: boolean
  opciones: string
}

export const aEdicion = (a: Atributo): AtributoEnEdicion => ({
  fila: String(a.id),
  id: a.id,
  etiqueta: a.etiqueta,
  tipo_dato: a.tipo_dato,
  obligatorio: a.obligatorio,
  opciones: (a.opciones ?? []).join(', '),
})

const OPCIONES_TIPO = Object.entries(TIPOS_DATO).map(([value, label]) => ({ value, label }))

interface Props {
  atributos: AtributoEnEdicion[]
  alCambiar: (atributos: AtributoEnEdicion[]) => void
  /** Errores del servidor por campo, ej. "atributos.0.etiqueta". */
  errores?: Record<string, string>
}

export function EditorAtributos({ atributos, alCambiar, errores = {} }: Props) {
  const cambiar = (i: number, cambio: Partial<AtributoEnEdicion>) => alCambiar(atributos.map((a, j) => (j === i ? { ...a, ...cambio } : a)))

  function mover(i: number, destino: number) {
    const copia = [...atributos]
    copia.splice(destino, 0, ...copia.splice(i, 1))
    alCambiar(copia)
  }

  const agregar = () =>
    alCambiar([...atributos, { fila: `nuevo-${Date.now()}-${atributos.length}`, etiqueta: '', tipo_dato: 'texto', obligatorio: false, opciones: '' }])

  function errorOpciones(i: number) {
    const campo = Object.keys(errores).find((c) => c === `atributos.${i}.opciones` || c.startsWith(`atributos.${i}.opciones.`))
    return campo && errores[campo]
  }

  return (
    <div className="grid gap-3">
      {atributos.length === 0 && <p className="text-sm text-muted-foreground">Sin atributos técnicos.</p>}
      {atributos.map((a, i) => (
        <div key={a.fila} className="grid gap-3 rounded-lg border p-3">
          <div className="grid items-start gap-3 sm:grid-cols-[1fr_12rem_auto]">
            <CampoFormulario
              id={`atributo-${a.fila}`}
              etiqueta="Nombre"
              value={a.etiqueta}
              error={errores[`atributos.${i}.etiqueta`] ?? errores[`atributos.${i}.id`]}
              onChange={(e) => cambiar(i, { etiqueta: e.target.value })}
            />
            <CampoSeleccion
              id={`atributo-${a.fila}-tipo`}
              etiqueta="Tipo de dato"
              items={OPCIONES_TIPO}
              valor={a.tipo_dato}
              alCambiar={(v) => cambiar(i, { tipo_dato: v as TipoDato })}
              error={errores[`atributos.${i}.tipo_dato`]}
            />
            <div className="flex sm:pt-6">
              <Button type="button" variant="ghost" size="icon" aria-label="Subir" disabled={i === 0} onClick={() => mover(i, i - 1)}>
                <ArrowUp />
              </Button>
              <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label="Bajar"
                disabled={i === atributos.length - 1}
                onClick={() => mover(i, i + 1)}
              >
                <ArrowDown />
              </Button>
              <Button
                type="button"
                variant="ghost"
                size="icon"
                className="text-destructive"
                aria-label={`Quitar ${a.etiqueta || 'atributo'}`}
                onClick={() => alCambiar(atributos.filter((_, j) => j !== i))}
              >
                <Trash2 />
              </Button>
            </div>
          </div>
          {a.tipo_dato === 'lista' && (
            <CampoFormulario
              id={`atributo-${a.fila}-opciones`}
              etiqueta="Opciones (separadas por comas)"
              placeholder="Láser, Tinta"
              value={a.opciones}
              error={errorOpciones(i)}
              onChange={(e) => cambiar(i, { opciones: e.target.value })}
            />
          )}
          <Label className="font-normal">
            <Checkbox checked={a.obligatorio} onCheckedChange={(v) => cambiar(i, { obligatorio: v === true })} />
            Obligatorio
          </Label>
        </div>
      ))}
      {errores.atributos && <p className="text-sm text-destructive">{errores.atributos}</p>}
      <div>
        <Button type="button" variant="outline" size="sm" onClick={agregar}>
          <Plus /> Agregar atributo
        </Button>
      </div>
    </div>
  )
}
