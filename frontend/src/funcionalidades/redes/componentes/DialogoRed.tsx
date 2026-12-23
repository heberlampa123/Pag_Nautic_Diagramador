import { useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useDominios, useVlans } from '@/funcionalidades/vlans/hooks'
import { useDetalle } from '@/hooks/useDetalle'
import { useGuardarRed } from '../hooks'
import type { RedPlan, RedSinPlan } from '../tipos'

const SIN_VLAN = '0'

/** Una red nueva —vacía o con los datos de un router que ya la usa— o una del plan. */
export type ModoRed = { modo: 'registrar'; desde?: RedSinPlan } | { modo: 'editar'; red: RedPlan }

export function DialogoRed({ abierto, alCerrar }: { abierto: ModoRed | null; alCerrar: () => void }) {
  return (
    <DialogoFormulario abierto={!!abierto} alCerrar={alCerrar}>
      {abierto && <Campos abierto={abierto} alCerrar={alCerrar} />}
    </DialogoFormulario>
  )
}

function Campos({ abierto, alCerrar }: { abierto: ModoRed; alCerrar: () => void }) {
  const red = abierto.modo === 'editar' ? abierto.red : null
  const inicial = abierto.modo === 'editar' ? abierto.red : abierto.desde
  const [f, setF] = useState({
    red: inicial?.red ?? '',
    puerta: inicial?.puerta_enlace ?? '',
    vlan: String(inicial?.vlan?.id ?? SIN_VLAN),
    descripcion: red?.descripcion ?? '',
  })
  const { data: dominios } = useDominios()
  const { data: vlans = [] } = useVlans()
  const { abrir } = useDetalle()
  const guardar = useGuardarRed()
  const errores = guardar.error ? leerErrores(guardar.error) : null
  const dominio = red?.dominio_direccionamiento_id ?? dominios?.find((d) => d.por_defecto)?.id
  const poner = (cambio: Partial<typeof f>) => setF((d) => ({ ...d, ...cambio }))

  /** Lo habitual es que el router tenga la primera IP. */
  function proponerPuerta() {
    const partes = /^(\d{1,3}\.\d{1,3}\.\d{1,3})\.(\d{1,3})\/\d+$/.exec(f.red.trim())
    if (partes && !f.puerta) poner({ puerta: `${partes[1]}.${Number(partes[2]) + 1}` })
  }

  return (
    <Formulario
      id="form-red"
      titulo={red ? 'Editar red' : 'Registrar red'}
      descripcion="El plan sirve para ordenar las IP: guardarlo no cambia la configuración de ningún router."
      enviar={red ? 'Guardar' : 'Registrar'}
      deshabilitado={guardar.isPending || !dominio}
      error={errores && (errores.general ?? errores.campos.dominio_direccionamiento_id)}
      alCerrar={alCerrar}
      alEnviar={() =>
        guardar.mutate(
          {
            id: red?.id ?? null,
            datos: {
              ...(red ? {} : { dominio_direccionamiento_id: dominio }),
              red: f.red.trim(),
              puerta_enlace: f.puerta.trim() || null,
              vlan_id: f.vlan === SIN_VLAN ? null : Number(f.vlan),
              descripcion: f.descripcion.trim() || null,
            },
          },
          {
            onSuccess: (r) => {
              if (red) toast.success(`Red ${r.red} guardada.`)
              else toast.success(`Red ${r.red} registrada.`, { action: { label: 'Ver detalles', onClick: () => abrir('red', r.id) } })
              alCerrar()
            },
          },
        )
      }
    >
      <CampoFormulario
        id="red"
        etiqueta="Red"
        autoFocus
        className="font-mono"
        placeholder="172.16.0.0/22"
        value={f.red}
        error={errores?.campos.red}
        onChange={(e) => poner({ red: e.target.value })}
        onBlur={proponerPuerta}
      />
      <CampoFormulario
        id="puerta"
        etiqueta="Puerta de enlace (IP del router)"
        className="font-mono"
        placeholder="172.16.0.1"
        value={f.puerta}
        error={errores?.campos.puerta_enlace}
        onChange={(e) => poner({ puerta: e.target.value })}
      />
      <CampoSeleccion
        id="vlan"
        etiqueta="VLAN"
        items={[
          { value: SIN_VLAN, label: 'Sin VLAN' },
          ...vlans
            .filter((v) => v.dominio.id === dominio && (v.numero !== 1 || v.id === red?.vlan?.id))
            .map((v) => ({ value: String(v.id), label: `${v.numero} · ${v.nombre}` })),
        ]}
        valor={f.vlan}
        alCambiar={(vlan) => poner({ vlan })}
        error={errores?.campos.vlan_id}
      />
      <CampoFormulario
        id="descripcion"
        etiqueta="Para qué es (opcional)"
        placeholder="Laboratorios del Piso 2"
        value={f.descripcion}
        error={errores?.campos.descripcion}
        onChange={(e) => poner({ descripcion: e.target.value })}
      />
    </Formulario>
  )
}
