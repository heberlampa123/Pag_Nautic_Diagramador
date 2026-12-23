import { useState, type FormEvent } from 'react'
import { Plus, Tags, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { TarjetaPanel } from '@/componentes/comunes/TarjetaPanel'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { errores } from '@/funcionalidades/topologia/errores'
import { MASCARAS, moverARed } from '@/funcionalidades/topologia/ipv4'
import { useGuardarRedVlan, useQuitarRedVlan, useSugerirRedVlan, useVlans } from '../hooks'
import { nombreVlan, type DatosRedVlan, type RedVlan, type Vlan } from '../tipos'

/** Red de cada VLAN en el router: su puerta de enlace y el rango que entrega por DHCP. */
export function RedesVlan({ dispositivoId, redes, puede }: { dispositivoId: number; redes: RedVlan[]; puede: boolean }) {
  const [editada, setEditada] = useState<{ vlan: Vlan; datos: DatosRedVlan } | null>(null)
  const [agregar, setAgregar] = useState(false)
  const { data: vlans } = useVlans(agregar)
  const sugerir = useSugerirRedVlan()
  const libres = vlans?.filter((v) => v.numero !== 1 && !redes.some((r) => r.vlan.numero === v.numero)) ?? []

  if (editada) {
    return (
      <TarjetaPanel titulo={`Red de la ${nombreVlan(editada.vlan)}`} icono={Tags}>
        <Formulario dispositivoId={dispositivoId} vlan={editada.vlan} inicial={editada.datos} existe={redes.some((r) => r.vlan.id === editada.vlan.id)} alTerminar={() => setEditada(null)} />
      </TarjetaPanel>
    )
  }
  return (
    <TarjetaPanel
      titulo="Redes por VLAN"
      icono={Tags}
      accion={
        puede &&
        !agregar && (
          <Button variant="outline" size="sm" onClick={() => setAgregar(true)}>
            <Plus /> Agregar
          </Button>
        )
      }
    >
      <div className="grid grid-cols-[minmax(0,1fr)] gap-2">
        {redes.length === 0 && !agregar && (
          <p className="text-xs text-muted-foreground">Cada VLAN necesita su red en el router. Se crea sola al asignar la VLAN a un equipo.</p>
        )}
        {agregar && (
          <div className="grid grid-cols-[minmax(0,1fr)] gap-2 rounded-md border p-2">
            {vlans && libres.length === 0 ? (
              <p className="text-xs text-muted-foreground">No quedan VLAN sin red en este router.</p>
            ) : (
              <CampoSeleccion
                id={`red-vlan-${dispositivoId}`}
                etiqueta="VLAN"
                items={libres.map((v) => ({ value: String(v.id), label: `${v.numero} · ${v.nombre}` }))}
                valor={null}
                deshabilitado={sugerir.isPending}
                alCambiar={(id) => {
                  const vlan = libres.find((v) => v.id === Number(id))
                  if (!vlan) return
                  sugerir.mutate(
                    { dispositivoId, vlanId: vlan.id },
                    {
                      onSuccess: (datos) => {
                        setAgregar(false)
                        setEditada({ vlan, datos })
                      },
                      onError: (e) => toast.error(mensajeError(e)),
                    },
                  )
                }}
              />
            )}
            <Button size="sm" variant="ghost" className="justify-self-start" onClick={() => setAgregar(false)}>
              Cancelar
            </Button>
          </div>
        )}
        {redes.length > 0 && (
          <ul className="divide-y overflow-hidden rounded-md border">
            {redes.map((r) => (
              <li key={r.vlan.id}>
                <button
                  type="button"
                  disabled={!puede}
                  title={puede ? 'Cambiar la red de esta VLAN' : undefined}
                  onClick={() => setEditada({ vlan: r.vlan, datos: r })}
                  className="grid w-full gap-0.5 p-2 text-left text-xs outline-none enabled:cursor-pointer enabled:hover:bg-primary/5 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                >
                  <span className="flex items-center gap-1.5 text-sm font-medium">
                    <span className="size-3 shrink-0 rounded" style={{ background: r.vlan.color }} aria-hidden />
                    <span className="truncate">{nombreVlan(r.vlan)}</span>
                  </span>
                  <span className="font-mono">
                    {r.ip_lan}/{r.prefijo_lan}
                  </span>
                  <span className="text-muted-foreground">{r.dhcp_activo ? `Entrega de ${r.dhcp_inicio} a ${r.dhcp_fin}` : 'DHCP apagado'}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </TarjetaPanel>
  )
}

function Formulario({ dispositivoId, vlan, inicial, existe, alTerminar }: { dispositivoId: number; vlan: Vlan; inicial: DatosRedVlan; existe: boolean; alTerminar: () => void }) {
  const guardar = useGuardarRedVlan()
  const quitar = useQuitarRedVlan()
  const [datos, setDatos] = useState<DatosRedVlan>({
    ip_lan: inicial.ip_lan,
    prefijo_lan: inicial.prefijo_lan,
    dhcp_activo: inicial.dhcp_activo,
    dhcp_inicio: inicial.dhcp_inicio,
    dhcp_fin: inicial.dhcp_fin,
    dns: inicial.dns,
  })
  const [error, setError] = useState<Record<string, string>>({})
  const poner = <K extends keyof DatosRedVlan>(k: K, v: DatosRedVlan[K]) => setDatos((d) => ({ ...d, [k]: v }))

  function enviar(ev: FormEvent) {
    ev.preventDefault()
    const limpio = (v: string | null) => v?.trim() || null
    guardar.mutate(
      {
        dispositivoId,
        vlanId: vlan.id,
        datos: {
          ...datos,
          ip_lan: datos.ip_lan.trim(),
          dhcp_inicio: datos.dhcp_activo ? limpio(datos.dhcp_inicio) : null,
          dhcp_fin: datos.dhcp_activo ? limpio(datos.dhcp_fin) : null,
          dns: limpio(datos.dns),
        },
      },
      {
        onSuccess: () => {
          toast.success(`Red de la ${nombreVlan(vlan)} guardada.`)
          alTerminar()
        },
        onError: (e) => setError(errores(e)),
      },
    )
  }

  const campo = (k: 'ip_lan' | 'dhcp_inicio' | 'dhcp_fin' | 'dns', etiqueta: string, alCambiar = (v: string) => poner(k, v), ejemplo?: string) => (
    <div className="grid gap-1">
      <Label htmlFor={`red-vlan-${k}`}>{etiqueta}</Label>
      <Input id={`red-vlan-${k}`} className="h-8 font-mono" placeholder={ejemplo} value={datos[k] ?? ''} onChange={(e) => alCambiar(e.target.value)} aria-invalid={!!error[k]} />
      {error[k] && <p className="text-xs text-destructive">{error[k]}</p>}
    </div>
  )

  return (
    <form className="grid grid-cols-[minmax(0,1fr)] gap-2" onSubmit={enviar} noValidate>
      {campo('ip_lan', 'IP del router en esta VLAN (puerta de enlace)', (ip) =>
        setDatos((d) =>
          /^\d{1,3}(\.\d{1,3}){3}$/.test(ip.trim()) && d.prefijo_lan >= 24
            ? { ...d, ip_lan: ip, dhcp_inicio: moverARed(d.dhcp_inicio, ip), dhcp_fin: moverARed(d.dhcp_fin, ip) }
            : { ...d, ip_lan: ip },
        ),
      )}
      <CampoSeleccion id="red-vlan-mascara" etiqueta="Máscara" items={MASCARAS} valor={String(datos.prefijo_lan)} alCambiar={(v) => poner('prefijo_lan', Number(v))} error={error.prefijo_lan} />
      <Label className="flex items-center gap-2 font-normal">
        <Checkbox checked={datos.dhcp_activo} onCheckedChange={(v) => poner('dhcp_activo', !!v)} /> Entregar IP por DHCP
      </Label>
      {datos.dhcp_activo && (
        <div className="grid grid-cols-2 gap-2">
          {campo('dhcp_inicio', 'Desde')}
          {campo('dhcp_fin', 'Hasta')}
        </div>
      )}
      {campo('dns', 'DNS para los equipos (opcional)', undefined, 'El mismo router')}
      {[error.general, error.vlan].filter(Boolean).map((m) => (
        <p key={m} className="text-xs text-destructive">
          {m}
        </p>
      ))}
      <div className="flex gap-2">
        <Button size="sm" type="submit" disabled={guardar.isPending || !datos.ip_lan.trim()}>
          {guardar.isPending ? 'Guardando…' : 'Guardar'}
        </Button>
        <Button size="sm" type="button" variant="ghost" onClick={alTerminar}>
          Cancelar
        </Button>
        {existe && (
          <Confirmacion
            disparador={<Button type="button" size="icon-sm" variant="ghost" className="ml-auto text-muted-foreground hover:text-destructive" title="Quitar" aria-label={`Quitar la red de la ${nombreVlan(vlan)}`} />}
            titulo={`Quitar la red de la ${nombreVlan(vlan)}`}
            descripcion="Los equipos de esta VLAN dejan de recibir IP y se quedan sin salida por este router."
            confirmar="Quitar"
            peligroso
            alConfirmar={() =>
              quitar.mutate(
                { dispositivoId, vlanId: vlan.id },
                {
                  onSuccess: () => {
                    toast.success('Red quitada.')
                    alTerminar()
                  },
                  onError: (e) => toast.error(mensajeError(e)),
                },
              )
            }
          >
            <Trash2 />
          </Confirmacion>
        )}
      </div>
    </form>
  )
}
