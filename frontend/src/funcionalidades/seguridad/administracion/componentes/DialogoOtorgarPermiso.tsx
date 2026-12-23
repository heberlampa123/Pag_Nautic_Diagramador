import { useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Label } from '@/componentes/ui/label'
import { Textarea } from '@/componentes/ui/textarea'
import { useDetalle } from '@/hooks/useDetalle'
import { aEntradaLocal, aIso } from '@/lib/fechas'
import { CampoFormulario } from '../../componentes/CampoFormulario'
import { leerErrores } from '../../errores'
import { useSesion } from '../../hooks/useSesion'
import type { CodigoPermiso, TipoAmbito } from '../../tipos'
import { useOtorgarPermisoExcepcional, usePermisos, useUsuariosActivos } from '../hooks'
import type { PermisoExcepcional, UsuarioAdmin } from '../tipos'
import { SelectorAmbito } from './SelectorAmbito'

const MAX_DIAS = 30
const DIA = 86_400_000

interface Props {
  abierto: boolean
  alCerrar: () => void
  /** Para quién, si ya se sabe. */
  usuario?: UsuarioAdmin
  /** Si se renueva, el permiso anterior: se copian usuario, permiso y ámbito, y empieza cuando termina. */
  renovando?: PermisoExcepcional
}

function inicial({ usuario, renovando }: Pick<Props, 'usuario' | 'renovando'>) {
  const inicio = renovando && new Date(renovando.finaliza_en) > new Date() ? new Date(renovando.finaliza_en) : new Date()
  const usuarioId = renovando?.usuario.id ?? usuario?.id
  return {
    usuarioId: usuarioId ? String(usuarioId) : null,
    permiso: (renovando?.permiso.codigo ?? null) as CodigoPermiso | null,
    tipo: (renovando?.ambito_tipo ?? 'institucion') as TipoAmbito,
    ambitoId: renovando?.ambito_id ? String(renovando.ambito_id) : null,
    inicia: aEntradaLocal(inicio),
    finaliza: aEntradaLocal(new Date(inicio.getTime() + 7 * DIA)),
    motivo: '',
  }
}

/** Otorga un permiso temporal a otro usuario: máximo 30 días y con motivo (RN-14). */
export function DialogoOtorgarPermiso({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar} ancha>
      <Campos {...props} />
    </DialogoFormulario>
  )
}

function Campos({ usuario, renovando, alCerrar }: Omit<Props, 'abierto'>) {
  const { abrir } = useDetalle()
  const [f, setF] = useState(() => inicial({ usuario, renovando }))
  const { usuario: yo } = useSesion()
  const usuarios = useUsuariosActivos()
  const permisos = usePermisos()
  const otorgar = useOtorgarPermisoExcepcional()
  const errores = otorgar.error ? leerErrores(otorgar.error) : null

  const dias = (new Date(f.finaliza).getTime() - new Date(f.inicia).getTime()) / DIA
  const listo = f.usuarioId && f.permiso && (f.tipo === 'institucion' || f.ambitoId) && f.inicia && f.finaliza

  function guardar() {
    otorgar.mutate(
      {
        usuario_id: Number(f.usuarioId),
        permiso: f.permiso!,
        ambito_tipo: f.tipo,
        ambito_id: f.tipo === 'institucion' ? null : Number(f.ambitoId),
        inicia_en: aIso(f.inicia),
        finaliza_en: aIso(f.finaliza),
        motivo: f.motivo,
      },
      {
        onSuccess: (p) => {
          toast.success(`Permiso ${renovando ? 'renovado' : 'otorgado'} a ${p.usuario.nombre}.`, {
            action: { label: 'Ver detalles', onClick: () => abrir('permiso', p.id) },
          })
          alCerrar()
        },
      },
    )
  }

  return (
    <Formulario
      id="form-otorgar"
      titulo={renovando ? 'Renovar permiso excepcional' : 'Otorgar permiso excepcional'}
      descripcion={`Máximo ${MAX_DIAS} días. No puede otorgarse a sí mismo. Vence solo al llegar la fecha de fin.`}
      enviar={renovando ? 'Renovar' : 'Otorgar'}
      deshabilitado={otorgar.isPending || !listo}
      error={errores?.general}
      alEnviar={guardar}
      alCerrar={alCerrar}
    >
      <CampoSeleccion
        id="usuario"
        etiqueta="Usuario"
        items={(usuarios.data ?? []).filter((u) => u.id !== yo?.id).map((u) => ({ value: String(u.id), label: `${u.nombre} (${u.usuario})` }))}
        valor={f.usuarioId}
        alCambiar={(v) => setF((d) => ({ ...d, usuarioId: v }))}
        deshabilitado={!!renovando || !!usuario}
        error={errores?.campos.usuario_id}
      />
      <CampoSeleccion
        id="permiso"
        etiqueta="Permiso"
        items={(permisos.data ?? []).map((p) => ({ value: p.codigo, label: p.nombre }))}
        valor={f.permiso}
        alCambiar={(v) => setF((d) => ({ ...d, permiso: v as CodigoPermiso }))}
        deshabilitado={!!renovando}
        error={errores?.campos.permiso}
      />
      {renovando ? (
        <p className="text-sm text-muted-foreground">Ámbito: {renovando.ambito_nombre}</p>
      ) : (
        <SelectorAmbito
          tipo={f.tipo}
          ambitoId={f.ambitoId}
          alCambiar={(tipo, ambitoId) => setF((d) => ({ ...d, tipo, ambitoId }))}
          errores={errores?.campos}
        />
      )}
      <div className="grid gap-3 sm:grid-cols-2">
        <CampoFormulario
          id="inicia"
          etiqueta="Inicio"
          type="datetime-local"
          value={f.inicia}
          error={errores?.campos.inicia_en}
          onChange={(e) => setF((d) => ({ ...d, inicia: e.target.value }))}
        />
        <CampoFormulario
          id="finaliza"
          etiqueta="Fin"
          type="datetime-local"
          value={f.finaliza}
          error={errores?.campos.finaliza_en}
          onChange={(e) => setF((d) => ({ ...d, finaliza: e.target.value }))}
        />
      </div>
      {Number.isFinite(dias) && dias > 0 && (
        <p className={dias > MAX_DIAS ? 'text-sm text-destructive' : 'text-sm text-muted-foreground'}>
          Duración: {dias.toFixed(1)} {dias === 1 ? 'día' : 'días'}{dias > MAX_DIAS && ` — supera el máximo de ${MAX_DIAS}`}
        </p>
      )}
      <div className="grid gap-2">
        <Label htmlFor="motivo">Motivo</Label>
        <Textarea
          id="motivo"
          value={f.motivo}
          aria-invalid={!!errores?.campos.motivo}
          placeholder={renovando ? 'Motivo de la renovación' : 'Por qué se necesita este permiso'}
          onChange={(e) => setF((d) => ({ ...d, motivo: e.target.value }))}
        />
        {errores?.campos.motivo && <p className="text-sm text-destructive">{errores.campos.motivo}</p>}
      </div>
    </Formulario>
  )
}
