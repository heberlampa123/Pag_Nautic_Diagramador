import { formatearDia } from '@/lib/fechas'
import { useEffect, useState } from 'react'
import { Pencil, Plus, Wrench } from 'lucide-react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { TarjetaPanel } from '@/componentes/comunes/TarjetaPanel'
import { Badge } from '@/componentes/ui/badge'
import { Button } from '@/componentes/ui/button'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useGuardarMantenimiento, useMantenimientos } from '../hooks'
import type { DatosMantenimiento, Mantenimiento } from '../tipos'
import { ListaAdjuntos } from './ListaAdjuntos'

const hoy = () => new Date().toLocaleDateString('en-CA')

const VACIO: DatosMantenimiento = {
  tipo: 'preventivo',
  tipo_ejecutor: 'interno',
  proveedor: null,
  fecha_inicio: '',
  fecha_fin: null,
  descripcion: '',
  resultado: null,
}

interface Props {
  dispositivoId: number
  puedeOperar: boolean
}

/** Mantenimientos preventivos y correctivos con sus adjuntos (RF-15, RF-49). */
export function Mantenimientos({ dispositivoId, puedeOperar }: Props) {
  const { data, isPending, isError } = useMantenimientos(dispositivoId)
  // null: cerrado; 0: nuevo; otro: el que se edita.
  const [editando, setEditando] = useState<Mantenimiento | 0 | null>(null)

  return (
    <>
      <TarjetaPanel
        titulo="Mantenimientos"
        icono={Wrench}
        accion={
          puedeOperar && (
            <Button variant="outline" size="sm" aria-label="Registrar mantenimiento" onClick={() => setEditando(0)}>
              <Plus /> Registrar
            </Button>
          )
        }
      >
        <div className="grid gap-3">
        {isPending && <p className="text-sm text-muted-foreground">Cargando…</p>}
        {isError && <p className="text-sm text-destructive">No se pudieron cargar los mantenimientos.</p>}
        {data?.length === 0 && <p className="text-sm text-muted-foreground">Sin mantenimientos registrados.</p>}
        {data?.map((m) => (
          <article key={m.id} className="grid gap-1 rounded-lg border p-2">
            <header className="flex flex-wrap items-center gap-2">
              <Badge variant={m.tipo === 'correctivo' ? 'destructive' : 'secondary'}>{m.tipo === 'correctivo' ? 'Correctivo' : 'Preventivo'}</Badge>
              <span className="text-xs">
                {formatearDia(m.fecha_inicio)} – {m.fecha_fin ? formatearDia(m.fecha_fin) : 'en curso'}
              </span>
              <span className="text-xs text-muted-foreground">
                {m.tipo_ejecutor === 'externo' ? m.proveedor : 'Personal de la UTIC'} · registró {m.responsable ?? '—'}
              </span>
              {puedeOperar && (
                <Button variant="ghost" size="sm" className="-ml-2" onClick={() => setEditando(m)}>
                  <Pencil /> {m.fecha_fin ? 'Editar' : 'Cerrar o editar'}
                </Button>
              )}
            </header>
            <p className="whitespace-pre-line">{m.descripcion}</p>
            {m.resultado && <p className="text-sm whitespace-pre-line">Resultado: {m.resultado}</p>}
            <ListaAdjuntos dispositivoId={dispositivoId} mantenimientoId={m.id} adjuntos={m.adjuntos} puedeModificar={puedeOperar} />
          </article>
        ))}
        </div>
      </TarjetaPanel>
      <DialogoMantenimiento dispositivoId={dispositivoId} mantenimiento={editando} alCerrar={() => setEditando(null)} />
    </>
  )
}

function DialogoMantenimiento({ dispositivoId, mantenimiento, alCerrar }: { dispositivoId: number; mantenimiento: Mantenimiento | 0 | null; alCerrar: () => void }) {
  const [f, setF] = useState<DatosMantenimiento>(VACIO)
  const guardado = useGuardarMantenimiento()
  const errores = guardado.error ? leerErrores(guardado.error) : null
  const cambiar = (c: Partial<DatosMantenimiento>) => setF((d) => ({ ...d, ...c }))

  useEffect(() => {
    if (mantenimiento === null) return
    if (mantenimiento === 0) setF({ ...VACIO, fecha_inicio: hoy() })
    else {
      const { id: _id, responsable: _r, adjuntos: _a, ...datos } = mantenimiento
      setF(datos)
    }
    guardado.reset()
    // Solo al abrir: reinicia el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [mantenimiento])

  function enviar() {
    guardado.mutate(
      { id: dispositivoId, mantenimientoId: mantenimiento ? mantenimiento.id : null, datos: { ...f, proveedor: f.tipo_ejecutor === 'externo' ? f.proveedor : null } },
      {
        onSuccess: () => {
          toast.success(mantenimiento ? 'Mantenimiento guardado.' : 'Mantenimiento registrado: puede adjuntarle archivos en la lista.')
          alCerrar()
        },
      },
    )
  }

  const e = errores?.campos ?? {}

  return (
    <DialogoFormulario abierto={mantenimiento !== null} alCerrar={alCerrar} ancha>
      <Formulario
        id="form-mantenimiento"
        titulo={mantenimiento ? 'Editar mantenimiento' : 'Registrar mantenimiento'}
        descripcion="Queda en el historial del dispositivo. El estado se cambia aparte («Cambiar estado»)."
        enviar={mantenimiento ? 'Guardar' : 'Registrar'}
        deshabilitado={guardado.isPending}
        error={errores?.general ?? e.dispositivo}
        alEnviar={enviar}
        alCerrar={alCerrar}
      >
        <div className="grid items-start gap-3 sm:grid-cols-2">
          <CampoSeleccion
            id="tipo-mantenimiento"
            etiqueta="Tipo"
            items={[
              { value: 'preventivo', label: 'Preventivo' },
              { value: 'correctivo', label: 'Correctivo' },
            ]}
            valor={f.tipo}
            alCambiar={(v) => cambiar({ tipo: v as DatosMantenimiento['tipo'] })}
            error={e.tipo}
          />
          <CampoSeleccion
            id="ejecutor"
            etiqueta="Lo realiza"
            items={[
              { value: 'interno', label: 'Personal de la UTIC' },
              { value: 'externo', label: 'Proveedor externo' },
            ]}
            valor={f.tipo_ejecutor}
            alCambiar={(v) => cambiar({ tipo_ejecutor: v as DatosMantenimiento['tipo_ejecutor'] })}
            error={e.tipo_ejecutor}
          />
          {f.tipo_ejecutor === 'externo' && (
            <CampoFormulario
              id="proveedor-mantenimiento"
              etiqueta="Proveedor"
              maxLength={150}
              value={f.proveedor ?? ''}
              error={e.proveedor}
              onChange={(ev) => cambiar({ proveedor: ev.target.value || null })}
            />
          )}
          <CampoFormulario
            id="fecha-inicio"
            etiqueta="Inicio"
            type="date"
            value={f.fecha_inicio}
            error={e.fecha_inicio}
            onChange={(ev) => cambiar({ fecha_inicio: ev.target.value })}
          />
          <CampoFormulario
            id="fecha-fin"
            etiqueta="Fin (vacío: en curso)"
            type="date"
            value={f.fecha_fin ?? ''}
            error={e.fecha_fin}
            onChange={(ev) => cambiar({ fecha_fin: ev.target.value || null })}
          />
          <div className="grid gap-2 sm:col-span-2">
            <Label htmlFor="descripcion-mantenimiento">Descripción</Label>
            <Textarea
              id="descripcion-mantenimiento"
              maxLength={2000}
              value={f.descripcion}
              aria-invalid={!!e.descripcion}
              onChange={(ev) => cambiar({ descripcion: ev.target.value })}
            />
            {e.descripcion && <p className="text-sm text-destructive">{e.descripcion}</p>}
          </div>
          <div className="grid gap-2 sm:col-span-2">
            <Label htmlFor="resultado-mantenimiento">Resultado (opcional)</Label>
            <Textarea
              id="resultado-mantenimiento"
              maxLength={2000}
              value={f.resultado ?? ''}
              onChange={(ev) => cambiar({ resultado: ev.target.value || null })}
            />
            {e.resultado && <p className="text-sm text-destructive">{e.resultado}</p>}
          </div>
        </div>
      </Formulario>
    </DialogoFormulario>
  )
}
