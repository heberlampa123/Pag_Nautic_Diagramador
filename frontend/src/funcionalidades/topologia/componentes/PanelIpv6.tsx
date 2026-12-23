import { useState, type FormEvent } from 'react'
import { AlertTriangle, Network, Pencil } from 'lucide-react'
import { toast } from 'sonner'
import { TarjetaPanel } from '@/componentes/comunes/TarjetaPanel'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { errores } from '../errores'
import { useCambiarIp } from '../hooks'
import type { ConfiguracionRouter, DatosIpv6, EstadoIp, EstadoIpv6, ModoIpv6 } from '../tipos'

const MODOS: Record<ModoIpv6, string> = { ninguna: 'Sin IPv6', auto: 'Automática', manual: 'Manual' }

const ORIGEN: Record<EstadoIpv6['origen'], string> = {
  ninguna: 'Sin IPv6',
  auto: 'Automática (SLAAC)',
  manual: 'Manual',
  sin_conexion: 'Sin cable ni Wi-Fi',
  sin_mac: 'Automática (sin MAC)',
  enlace_local: 'Solo enlace local',
}

/** IPv6 del equipo, además de su IPv4: ninguna, automática (red del router más su MAC) o manual. */
export function PanelIpv6({ dispositivoId, estado }: { dispositivoId: number; estado: EstadoIp }) {
  const cambiar = useCambiarIp()
  const [editando, setEditando] = useState(false)
  const e = estado.ipv6
  const puede = estado.puede_configurar

  function elegir(modo: ModoIpv6) {
    if (modo === 'manual') return setEditando(true)
    setEditando(false)
    if (e.modo === modo) return
    cambiar.mutate(
      { accion: 'ipv6', dispositivoId, datos: { modo, ip: null, prefijo: null, puerta_enlace: null } },
      { onSuccess: () => toast.success(modo === 'auto' ? 'IPv6 automática activada.' : 'El equipo queda sin IPv6.'), onError: (err) => toast.error(mensajeError(err)) },
    )
  }

  return (
    <TarjetaPanel titulo="Dirección IPv6" icono={Network}>
      {e.modo === 'ninguna' ? (
        !puede && <p className="text-sm text-muted-foreground">Sin IPv6.</p>
      ) : editando ? null : (
        <div className="grid gap-2">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span className="font-mono text-sm font-semibold break-all">{e.ip ?? (e.red ? `${e.red}/${e.prefijo}` : '—')}</span>
            <span className="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{ORIGEN[e.origen]}</span>
          </div>
          {e.origen === 'sin_mac' && (
            <p className="text-xs text-muted-foreground">
              Es la red: el final de la dirección lo elige el equipo. Anote su MAC para calcularla o escriba la real en Manual.
            </p>
          )}
          {e.router && <p className="text-xs text-muted-foreground">Red anunciada por {e.router}</p>}
          <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
            {e.prefijo !== null && (
              <>
                <dt className="text-muted-foreground">Prefijo</dt>
                <dd className="text-right font-mono">/{e.prefijo}</dd>
              </>
            )}
            {e.puerta_enlace && (
              <>
                <dt className="text-muted-foreground">Puerta de enlace</dt>
                <dd className="text-right font-mono break-all">{e.puerta_enlace}</dd>
              </>
            )}
          </dl>
          {e.alertas.map((a) => (
            <p key={a} className="flex gap-1 text-xs text-amber-700 dark:text-amber-400">
              <AlertTriangle className="mt-0.5 size-3.5 shrink-0" /> <span className="min-w-0 break-words">{a}</span>
            </p>
          ))}
        </div>
      )}
      {puede && (
        <div className={`grid gap-2 ${e.modo === 'ninguna' || editando ? '' : 'mt-3 border-t pt-3'}`}>
          <div className="grid grid-cols-3 gap-1 rounded-md bg-muted p-1" role="radiogroup" aria-label="Obtener IPv6">
            {(Object.keys(MODOS) as ModoIpv6[]).map((m) => {
              const activo = editando ? m === 'manual' : e.modo === m
              return (
                <button
                  key={m}
                  type="button"
                  role="radio"
                  aria-checked={activo}
                  disabled={cambiar.isPending}
                  className={`rounded px-2 py-1 text-xs ${activo ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
                  onClick={() => elegir(m)}
                >
                  {MODOS[m]}
                </button>
              )
            })}
          </div>
          {e.modo === 'manual' && !editando && (
            <Button size="sm" variant="outline" onClick={() => setEditando(true)}>
              <Pencil /> Cambiar IPv6 manual
            </Button>
          )}
          {editando && <FormularioIpv6 dispositivoId={dispositivoId} estado={e} alTerminar={() => setEditando(false)} />}
        </div>
      )}
    </TarjetaPanel>
  )
}

function FormularioIpv6({ dispositivoId, estado: e, alTerminar }: { dispositivoId: number; estado: EstadoIpv6; alTerminar: () => void }) {
  const cambiar = useCambiarIp()
  // Se propone lo que ya tiene; una de enlace local no se fija a mano.
  const actual = e.origen === 'enlace_local' ? null : e
  const [ip, setIp] = useState(actual?.ip ?? '')
  const [prefijo, setPrefijo] = useState(String(e.prefijo ?? 64))
  const [puerta, setPuerta] = useState(actual?.puerta_enlace ?? '')
  const [error, setError] = useState<Record<string, string>>({})

  function guardar(ev: FormEvent) {
    ev.preventDefault()
    const datos: DatosIpv6 = { modo: 'manual', ip: ip.trim(), prefijo: Number(prefijo) || null, puerta_enlace: puerta.trim() || null }
    cambiar.mutate(
      { accion: 'ipv6', dispositivoId, datos },
      {
        onSuccess: () => {
          toast.success('IPv6 fijada.')
          alTerminar()
        },
        onError: (err) => setError(errores(err)),
      },
    )
  }

  const campo = (k: string, etiqueta: string, valor: string, poner: (v: string) => void, ejemplo: string, tipo = 'text') => (
    <div className="grid gap-1">
      <Label htmlFor={`ipv6-${k}-${dispositivoId}`}>{etiqueta}</Label>
      <Input
        id={`ipv6-${k}-${dispositivoId}`}
        type={tipo}
        min={tipo === 'number' ? 1 : undefined}
        max={tipo === 'number' ? 128 : undefined}
        className="h-8 font-mono"
        placeholder={ejemplo}
        value={valor}
        onChange={(ev) => poner(ev.target.value)}
        aria-invalid={!!error[k]}
      />
      {error[k] && <p className="text-xs text-destructive">{error[k]}</p>}
    </div>
  )

  return (
    <form className="grid gap-2 rounded-md border p-2" onSubmit={guardar} noValidate>
      {campo('ip', 'Dirección IPv6', ip, setIp, '2001:db8:10::20')}
      {campo('prefijo', 'Prefijo', prefijo, setPrefijo, '64', 'number')}
      {campo('puerta_enlace', 'Puerta de enlace (opcional)', puerta, setPuerta, '2001:db8:10::1')}
      {error.general && <p className="text-xs text-destructive">{error.general}</p>}
      <div className="flex gap-2">
        <Button size="sm" type="submit" disabled={cambiar.isPending || !ip.trim()}>
          {cambiar.isPending ? 'Guardando…' : 'Guardar'}
        </Button>
        <Button size="sm" type="button" variant="ghost" onClick={alTerminar}>
          Cancelar
        </Button>
      </div>
    </form>
  )
}

export function RedIpv6({ dispositivoId, router: r, puede }: { dispositivoId: number; router: ConfiguracionRouter; puede: boolean }) {
  const cambiar = useCambiarIp()
  const [editando, setEditando] = useState(false)
  const [red, setRed] = useState('')
  const [error, setError] = useState<string | null>(null)

  function abrir() {
    setRed(r.red_ipv6 ? `${r.red_ipv6}/64` : '')
    setError(null)
    setEditando(true)
  }

  function guardar(ev: FormEvent) {
    ev.preventDefault()
    cambiar.mutate(
      { accion: 'red_ipv6', dispositivoId, datos: red.trim() || null },
      {
        onSuccess: () => {
          toast.success(red.trim() ? 'Red IPv6 guardada.' : 'El router queda sin IPv6.')
          setEditando(false)
        },
        onError: (err) => {
          const e = errores(err)
          setError(e.red ?? e.general)
        },
      },
    )
  }

  if (editando) {
    const id = `red-ipv6-${dispositivoId}`
    return (
      <form className="grid gap-1 rounded-md border p-2" onSubmit={guardar}>
        <Label htmlFor={id}>Red IPv6 (vacía para quitarla)</Label>
        <Input id={id} className="h-8 font-mono" placeholder="2001:db8:10::/64" value={red} onChange={(ev) => setRed(ev.target.value)} aria-invalid={!!error} autoFocus />
        {error && <p className="text-xs text-destructive">{error}</p>}
        <div className="mt-1 flex gap-2">
          <Button size="sm" type="submit" disabled={cambiar.isPending}>
            Guardar
          </Button>
          <Button size="sm" type="button" variant="ghost" onClick={() => setEditando(false)}>
            Cancelar
          </Button>
        </div>
      </form>
    )
  }
  return (
    <div className="flex items-center justify-between gap-2 border-t pt-2">
      <span className="text-muted-foreground">Red IPv6</span>
      <span className="flex min-w-0 items-center gap-1">
        <span className="min-w-0 text-right font-mono break-all" title={r.ipv6_lan ? `El router usa ${r.ipv6_lan}` : undefined}>
          {r.red_ipv6 && `${r.red_ipv6}/64`}
        </span>
        {puede && (
          <Button size="sm" variant="ghost" onClick={abrir}>
            {r.red_ipv6 ? 'Cambiar' : 'Agregar IPv6'}
          </Button>
        )}
      </span>
    </div>
  )
}
