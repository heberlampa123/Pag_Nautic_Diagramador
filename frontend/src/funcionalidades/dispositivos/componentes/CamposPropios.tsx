import { Card, CardContent, CardHeader, CardTitle } from '@/componentes/ui/card'
import type { Atributo } from '@/funcionalidades/catalogo/tipos'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import type { DatosPropios } from '../tipos'
import { CampoAtributo } from './CampoAtributo'

type CampoTexto = Exclude<keyof DatosPropios, 'atributos' | 'nombre' | 'capacidad_rack_u'>

interface Props {
  f: DatosPropios
  alCambiar: (cambio: Partial<DatosPropios>) => void
  tipo: { icono: string; es_pasivo: boolean; es_rack: boolean } | undefined
  atributos: Atributo[]
  errores: Record<string, string>
}

export function CamposPropios({ f, alCambiar, tipo, atributos, errores }: Props) {
  const campo = (id: CampoTexto, etiqueta: string, extra: { type?: string; placeholder?: string } = {}) => (
    <CampoFormulario
      id={id}
      etiqueta={etiqueta}
      {...extra}
      value={f[id] ?? ''}
      error={errores[id]}
      onChange={(e) => alCambiar({ [id]: e.target.value || null })}
    />
  )

  return (
    <>
      <Card>
        <CardHeader>
          <CardTitle>Identificación</CardTitle>
        </CardHeader>
        <CardContent className="grid items-start gap-3 sm:grid-cols-2">
          {campo('codigo_patrimonial', tipo?.es_pasivo ? 'Código patrimonial (opcional)' : 'Código patrimonial (vacío: queda pendiente)', {
            placeholder: 'UPEA-AF-00125',
          })}
          {campo('numero_serie', 'Número de serie (opcional)')}
          {!tipo?.es_pasivo && !tipo?.es_rack && campo('direccion_mac', 'MAC (opcional)', { placeholder: 'AA:BB:CC:DD:EE:FF' })}
          {(tipo?.icono === 'switch' || f.nombre_stack) && campo('nombre_stack', 'Stack (opcional)')}
          {tipo?.es_rack && (
            <CampoFormulario
              id="capacidad_rack_u"
              etiqueta="Capacidad (U)"
              type="number"
              min={1}
              max={60}
              placeholder="42"
              value={f.capacidad_rack_u ?? ''}
              error={errores.capacidad_rack_u}
              onChange={(e) => alCambiar({ capacidad_rack_u: e.target.value === '' ? null : Number(e.target.value) })}
            />
          )}
        </CardContent>
      </Card>

      {atributos.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle>Atributos técnicos</CardTitle>
          </CardHeader>
          <CardContent className="grid items-start gap-3 sm:grid-cols-2">
            {atributos.map((a) => (
              <CampoAtributo
                key={a.clave}
                atributo={a}
                valor={f.atributos[a.clave] ?? null}
                alCambiar={(v) => alCambiar({ atributos: { ...f.atributos, [a.clave]: v } })}
                error={errores[`atributos.${a.clave}`]}
              />
            ))}
          </CardContent>
        </Card>
      )}

      <Card>
        <CardHeader>
          <CardTitle>Adquisición y garantía (opcional)</CardTitle>
        </CardHeader>
        <CardContent className="grid items-start gap-3 sm:grid-cols-3">
          {campo('fecha_adquisicion', 'Fecha de adquisición', { type: 'date' })}
          {campo('proveedor', 'Proveedor')}
          {campo('garantia_hasta', 'Garantía hasta', { type: 'date' })}
        </CardContent>
      </Card>
    </>
  )
}
