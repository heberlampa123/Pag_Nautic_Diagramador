import { useState } from 'react'
import { Cable, EthernetPort, Router, Rows4, type LucideIcon } from 'lucide-react'
import { toast } from 'sonner'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { EncabezadoPagina } from '@/componentes/comunes/EncabezadoPagina'
import { TarjetaCambio } from '@/componentes/comunes/Ficha'
import { Button } from '@/componentes/ui/button'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { PestanasCatalogo } from '../componentes/PestanasCatalogo'
import { useGuardarConvencion, useNomenclatura } from '../hooks'
import type { Convencion, ObjetivoNombre, VariableNombre } from '../tipos'

const OBJETIVOS: Record<ObjetivoNombre, { titulo: string; descripcion: string; icono: LucideIcon; tipo?: string }> = {
  dispositivo: { titulo: 'Dispositivos', descripcion: 'Equipos y elementos pasivos.', icono: Router },
  punto_red: { titulo: 'Puntos de red', descripcion: 'Tipos con el ícono de punto de red (rosetas).', icono: EthernetPort, tipo: 'PR' },
  rack: { titulo: 'Racks y gabinetes', descripcion: 'Tipos marcados como rack.', icono: Rows4, tipo: 'RK' },
  cable: { titulo: 'Cables', descripcion: 'Etiqueta de las conexiones.', icono: Cable },
}

/** Reemplaza las variables por sus ejemplos, igual que el servidor al proponer un nombre. */
function vistaPrevia(patron: string, variables: VariableNombre[], tipo?: string) {
  const ejemplos = Object.fromEntries(variables.map((v) => [v.nombre, v.ejemplo]))
  if (tipo) ejemplos.tipo = tipo
  return patron
    .replace(/\{n(?::([1-6]))?\}/g, (_, digitos) => ejemplos.n.padStart(Number(digitos ?? 1), '0'))
    .replace(/\{([a-z]+)\}/g, (texto, nombre) => ejemplos[nombre] ?? texto)
    .toUpperCase()
}

const disponibles = (c: Convencion, variables: VariableNombre[]) => variables.filter((v) => c.variables.includes(v.nombre))

/** Convenciones de nombres con vista previa (RF-46). */
export default function PaginaNomenclatura() {
  const { data, isPending, isError } = useNomenclatura()
  const [editando, setEditando] = useState<Convencion | null>(null)

  return (
    <>
      <EncabezadoPagina titulo="Catálogos" descripcion="Con la nomenclatura el sistema propone los nombres; se pueden cambiar si no se repiten." />
      <PestanasCatalogo />

      {isPending && <p className="text-muted-foreground">Cargando…</p>}
      {isError && <p className="text-destructive">No se pudieron cargar las convenciones.</p>}
      {data && (
        <div className="grid gap-3 sm:grid-cols-2">
          {data.data.map((c) => {
            const { titulo, icono, tipo } = OBJETIVOS[c.objetivo]
            return (
              <TarjetaCambio
                key={c.objetivo}
                icono={icono}
                etiqueta={titulo}
                valor={vistaPrevia(c.patron, disponibles(c, data.variables), tipo)}
                detalle={c.patron}
                accion={{ texto: 'Cambiar', nombre: `Cambiar la convención de ${titulo.toLowerCase()}`, alPresionar: () => setEditando(c) }}
              />
            )
          })}
        </div>
      )}

      <DialogoFormulario abierto={!!editando} alCerrar={() => setEditando(null)}>
        {editando && data && <Campos convencion={editando} variables={disponibles(editando, data.variables)} alCerrar={() => setEditando(null)} />}
      </DialogoFormulario>
    </>
  )
}

function Campos({ convencion, variables, alCerrar }: { convencion: Convencion; variables: VariableNombre[]; alCerrar: () => void }) {
  const { objetivo } = convencion
  const { titulo, descripcion, tipo } = OBJETIVOS[objetivo]
  const [patron, setPatron] = useState(convencion.patron)
  const guardado = useGuardarConvencion()
  const errores = guardado.error ? leerErrores(guardado.error) : null

  return (
    <Formulario
      id="form-convencion"
      titulo={`Nombres de ${titulo.toLowerCase()}`}
      descripcion={descripcion}
      enviar="Guardar"
      deshabilitado={guardado.isPending || patron.trim() === convencion.patron}
      error={errores?.general}
      alEnviar={() =>
        guardado.mutate(
          { objetivo, patron: patron.trim() },
          {
            onSuccess: () => {
              toast.success(`Convención de «${titulo}» guardada.`)
              alCerrar()
            },
          },
        )
      }
      alCerrar={alCerrar}
    >
      <CampoFormulario
        id="patron"
        etiqueta="Convención"
        maxLength={150}
        autoFocus
        className="font-mono"
        value={patron}
        error={errores?.campos.patron}
        onChange={(e) => setPatron(e.target.value)}
      />
      <div className="grid gap-1.5">
        <span className="text-xs text-muted-foreground">Presione un dato para agregarlo:</span>
        <div className="flex flex-wrap gap-2">
          {variables.map((v) => (
            <Button key={v.nombre} type="button" variant="outline" size="sm" className="font-mono" title={v.descripcion} onClick={() => setPatron((p) => `${p}{${v.nombre}}`)}>
              {`{${v.nombre}}`}
            </Button>
          ))}
        </div>
      </div>
      <p className="rounded-lg bg-muted p-2.5 text-sm text-muted-foreground">
        Así quedará: <span className="font-mono font-medium break-all text-foreground">{vistaPrevia(patron, variables, tipo) || '—'}</span>
      </p>
    </Formulario>
  )
}
