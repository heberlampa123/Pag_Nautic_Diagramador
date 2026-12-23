import { useState } from 'react'
import { AlertTriangle, Globe, Network, Pencil, Router } from 'lucide-react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { TarjetaPanel } from '@/componentes/comunes/TarjetaPanel'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { RedesVlan } from '@/funcionalidades/vlans/componentes/RedesVlan'
import { VlanEquipo } from '@/funcionalidades/vlans/componentes/VlanEquipo'
import { ElegirRed } from '@/funcionalidades/redes/componentes/ElegirRed'
import { IpLibres } from '@/funcionalidades/redes/componentes/IpLibres'
import { ORIGENES_IP } from '@/funcionalidades/redes/origenes'
import { errores } from '../errores'
import { useCambiarIp, useIp } from '../hooks'
import { MASCARAS, moverARed } from '../ipv4'
import { AgregarMac } from './AgregarMac'
import { PanelIpv6, RedIpv6 } from './PanelIpv6'
import type { ConfiguracionRouter, DatosIp, DatosRouter, EstadoIp, OrigenIp } from '../tipos'

const ORIGEN: Record<OrigenIp, { texto: string; color: string; ayuda?: string }> = {
  dhcp: ORIGENES_IP.dhcp,
  estatica: ORIGENES_IP.estatica,
  apipa: { texto: 'Sin servidor DHCP (APIPA)', color: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' },
  fabrica: { texto: 'IP de fábrica', color: 'bg-muted text-muted-foreground' },
  sin_conexion: { texto: 'Sin cable ni Wi-Fi', color: 'bg-muted text-muted-foreground' },
  sin_ip: { texto: 'Sin IP', color: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' },
  no_administrable: { texto: 'No administrable (sin IP)', color: 'bg-muted text-muted-foreground' },
}

/**
 * Red del equipo elegido. Arriba lo que tiene ahora (IP, máscara, puerta de enlace,
 * DNS y de dónde la sacó); abajo cómo la obtiene: automática por DHCP o manual. En un router, además,
 * su red local y su servidor DHCP, que se activa con un clic.
 */
export function PanelIp({ dispositivoId }: { dispositivoId: number }) {
  const { data } = useIp(dispositivoId)
  if (!data) return null
  return (
    <>
      <TarjetaPanel titulo="Dirección IPv4" icono={Network} accion={<Internet estado={data} />}>
        <Estado dispositivoId={dispositivoId} estado={data} />
        {data.puede_configurar && data.origen !== 'no_administrable' && <ModoIp dispositivoId={dispositivoId} estado={data} />}
      </TarjetaPanel>
      {data.clase === 'cliente' && data.instalado && <VlanEquipo dispositivoId={dispositivoId} estado={data} />}
      {data.origen !== 'no_administrable' && <PanelIpv6 dispositivoId={dispositivoId} estado={data} />}
      {data.router && <RedRouter dispositivoId={dispositivoId} router={data.router} puede={data.puede_configurar} />}
      {data.router?.configurado && <RedesVlan dispositivoId={dispositivoId} redes={data.router.redes_vlan} puede={data.puede_configurar} />}
    </>
  )
}

/** Con o sin salida a internet, si el equipo está conectado. */
function Internet({ estado: e }: { estado: EstadoIp }) {
  if (!e.conectado) return null
  return (
    <span
      title={e.internet ? 'Con salida a internet' : 'Sin salida a internet'}
      className={`flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ${
        e.internet ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-muted-foreground'
      }`}
    >
      <Globe className="size-3.5" aria-hidden /> {e.internet ? 'Con internet' : 'Sin internet'}
    </span>
  )
}

function Estado({ dispositivoId, estado: e }: { dispositivoId: number; estado: EstadoIp }) {
  const origen = ORIGEN[e.origen]
  // La base de un switch, AP o router es del inventario; la del puerto se anota aquí.
  const macDelPuerto = e.mac_origen === 'equipo' ? null : e.mac_puerto
  const fila = (etiqueta: string, valor: string | null) =>
    valor && (
      <>
        <dt className="text-muted-foreground">{etiqueta}</dt>
        <dd className="text-right font-mono">{valor}</dd>
      </>
    )
  return (
    <div className="grid gap-2">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-mono text-xl font-semibold">{e.ip ?? '—'}</span>
        <span title={origen.ayuda} className={`rounded-full px-2 py-0.5 text-xs ${origen.color}`}>
          {origen.texto}
        </span>
      </div>
      {e.servidor && <p className="text-xs text-muted-foreground">Según el DHCP de {e.servidor.nombre}. Si ya conoce la real, anótela en «Manual».</p>}
      {e.clase === 'router' && e.ip && <p className="text-xs text-muted-foreground">IP del puerto WAN</p>}
      <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
        {fila('Máscara', e.mascara)}
        {fila('Puerta de enlace', e.puerta_enlace)}
        {fila('DNS', e.dns)}
        {!macDelPuerto && fila('MAC del equipo', e.mac)}
      </dl>
      {macDelPuerto && <AgregarMac key={macDelPuerto.id} dispositivoId={dispositivoId} puerto={macDelPuerto} actual={e.mac} puede={e.puede_anotar_mac} />}
      {e.alertas.map((a) => (
        <p key={a} className="flex gap-1 text-xs text-amber-700 dark:text-amber-400">
          <AlertTriangle className="mt-0.5 size-3.5 shrink-0" /> {a}
        </p>
      ))}
    </div>
  )
}

/** Automática o manual, con dos botones; al pasar a manual se proponen los valores que el equipo ya tiene. */
function ModoIp({ dispositivoId, estado: e }: { dispositivoId: number; estado: EstadoIp }) {
  const cambiar = useCambiarIp()
  const [editando, setEditando] = useState(false)
  const c = e.configuracion
  const puente = e.clase === 'puente'
  const etiqueta = e.clase === 'router' ? 'IP del puerto WAN' : 'Obtener IP'

  function automatica() {
    setEditando(false)
    if (c.modo === 'dhcp') return
    cambiar.mutate(
      { accion: 'equipo', dispositivoId, datos: { ...c, modo: 'dhcp', ip: null, prefijo: null, puerta_enlace: null, dns: null } },
      { onSuccess: () => toast.success('El equipo pide su IP por DHCP.'), onError: (err) => toast.error(mensajeError(err)) },
    )
  }

  return (
    <div className="mt-3 grid gap-2 border-t pt-3">
      <p className="text-xs font-medium text-muted-foreground">{etiqueta}</p>
      <div className="grid grid-cols-2 gap-1 rounded-md bg-muted p-1" role="radiogroup" aria-label={etiqueta}>
        {(['dhcp', 'estatica'] as const).map((m) => {
          const activo = editando ? m === 'estatica' : c.modo === m
          return (
            <button
              key={m}
              type="button"
              role="radio"
              aria-checked={activo}
              disabled={cambiar.isPending}
              className={`rounded px-2 py-1 text-xs ${activo ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
              onClick={() => (m === 'dhcp' ? automatica() : setEditando(true))}
            >
              {m === 'dhcp' ? 'Automática (DHCP)' : 'Manual'}
            </button>
          )
        })}
      </div>
      {c.modo === 'estatica' && !editando && (
        <Button size="sm" variant="outline" onClick={() => setEditando(true)}>
          <Pencil /> Cambiar IP manual
        </Button>
      )}
      {editando && <FormularioManual dispositivoId={dispositivoId} estado={e} alTerminar={() => setEditando(false)} />}
      {puente && !editando && <IpFabrica dispositivoId={dispositivoId} configuracion={c} />}
    </div>
  )
}

function FormularioManual({ dispositivoId, estado: e, alTerminar }: { dispositivoId: number; estado: EstadoIp; alTerminar: () => void }) {
  const cambiar = useCambiarIp()
  const c = e.configuracion
  // Se propone lo que el equipo tiene ahora (si no es APIPA): fijar la IP que el DHCP le dio es lo más común.
  const actual = e.origen === 'apipa' ? null : e
  const [datos, setDatos] = useState<DatosIp>({
    modo: 'estatica',
    ip: c.ip ?? actual?.ip ?? '',
    prefijo: c.prefijo ?? actual?.prefijo ?? 24,
    puerta_enlace: c.puerta_enlace ?? actual?.puerta_enlace ?? '',
    dns: c.dns ?? actual?.dns ?? '',
    ip_fabrica: c.ip_fabrica,
  })
  const [error, setError] = useState<Record<string, string>>({})
  const poner = <K extends keyof DatosIp>(k: K, v: DatosIp[K]) => setDatos((d) => ({ ...d, [k]: v }))
  const vacio = (v: string | null) => (v?.trim() ? v.trim() : null)

  function enviarIp(usarReserva = false) {
    const enviar = { ...datos, usar_reserva: usarReserva, ip: vacio(datos.ip), puerta_enlace: vacio(datos.puerta_enlace), dns: vacio(datos.dns) }
    cambiar.mutate(
      { accion: 'equipo', dispositivoId, datos: enviar },
      {
        onSuccess: () => {
          toast.success(`IP ${enviar.ip} anotada.`)
          alTerminar()
        },
        onError: (err) => setError(errores(err)),
      },
    )
  }

  const campo = (k: 'ip' | 'puerta_enlace' | 'dns', etiqueta: string, ejemplo: string) => (
    <div className="grid gap-1">
      <Label htmlFor={`ip-${k}-${dispositivoId}`}>{etiqueta}</Label>
      <Input
        id={`ip-${k}-${dispositivoId}`}
        className="h-8 font-mono"
        placeholder={ejemplo}
        value={datos[k] ?? ''}
        onChange={(ev) => {
          setError({})
          poner(k, ev.target.value)
        }}
        aria-invalid={!!error[k]}
      />
      {error[k] && <p className="text-xs text-destructive">{error[k]}</p>}
    </div>
  )

  return (
    <form
      className="grid gap-2 rounded-md border p-2"
      onSubmit={(ev) => {
        ev.preventDefault()
        enviarIp()
      }}
    >
      {campo('ip', 'Dirección IP', '192.168.1.20')}
      {error.reserva && (
        <Button size="sm" type="button" variant="outline" disabled={cambiar.isPending} onClick={() => enviarIp(true)}>
          Es para este equipo: usarla
        </Button>
      )}
      {e.clase !== 'router' && (
        <IpLibres
          dispositivoId={dispositivoId}
          elegida={datos.ip ?? ''}
          alElegir={(ip, prefijo, puerta_enlace) => {
            setError({})
            setDatos((d) => ({ ...d, ip, prefijo, puerta_enlace }))
          }}
        />
      )}
      <CampoSeleccion
        id={`ip-mascara-${dispositivoId}`}
        etiqueta="Máscara"
        items={MASCARAS}
        valor={String(datos.prefijo ?? 24)}
        alCambiar={(v) => poner('prefijo', Number(v))}
        error={error.prefijo}
      />
      {campo('puerta_enlace', 'Puerta de enlace', '192.168.1.1')}
      {campo('dns', 'DNS (opcional)', '8.8.8.8')}
      {error.general && <p className="text-xs text-destructive">{error.general}</p>}
      <div className="flex gap-2">
        <Button size="sm" type="submit" disabled={cambiar.isPending || !datos.ip?.trim()}>
          {cambiar.isPending ? 'Guardando…' : 'Guardar'}
        </Button>
        <Button size="sm" type="button" variant="ghost" onClick={alTerminar}>
          Cancelar
        </Button>
      </div>
    </form>
  )
}

/** Switch administrable o AP: la IP de su etiqueta, la que usa si no hay DHCP. */
function IpFabrica({ dispositivoId, configuracion: c }: { dispositivoId: number; configuracion: DatosIp }) {
  const cambiar = useCambiarIp()
  const [valor, setValor] = useState(c.ip_fabrica ?? '')
  const [error, setError] = useState<string | null>(null)
  const id = `ip-fabrica-${dispositivoId}`
  return (
    <form
      className="grid gap-1"
      onSubmit={(ev) => {
        ev.preventDefault()
        cambiar.mutate(
          { accion: 'equipo', dispositivoId, datos: { ...c, ip_fabrica: valor.trim() || null } },
          { onSuccess: () => {
              setError(null)
              toast.success('IP de fábrica guardada.')
            }, onError: (err) => setError(errores(err).ip_fabrica ?? mensajeError(err)) },
        )
      }}
    >
      <Label htmlFor={id}>IP de fábrica (si no hay DHCP)</Label>
      <div className="flex gap-2">
        <Input id={id} className="h-8 font-mono" placeholder="192.168.0.254" value={valor} onChange={(ev) => setValor(ev.target.value)} aria-invalid={!!error} />
        <Button size="sm" type="submit" variant="outline" disabled={cambiar.isPending || valor.trim() === (c.ip_fabrica ?? '')}>
          Guardar
        </Button>
      </div>
      {error && <p className="text-xs text-destructive">{error}</p>}
    </form>
  )
}

/** Red local del router y su DHCP: resumen, activar con un clic, editar y equipos que recibieron IP. */
function RedRouter({ dispositivoId, router: r, puede }: { dispositivoId: number; router: ConfiguracionRouter; puede: boolean }) {
  const cambiar = useCambiarIp()
  const [editando, setEditando] = useState(false)
  const ultimo = (ip: string | null) => ip?.split('.')[3] ?? ''

  function activar(datos: DatosRouter) {
    cambiar.mutate(
      { accion: 'router', dispositivoId, datos },
      { onSuccess: () => toast.success(`DHCP activo: entrega ${datos.dhcp_inicio} a ${datos.dhcp_fin}.`), onError: (err) => toast.error(mensajeError(err)) },
    )
  }

  return (
    <TarjetaPanel
      titulo="Red local y DHCP"
      icono={Router}
      accion={
        puede &&
        r.configurado &&
        !editando && (
          <Button variant="outline" size="sm" aria-label="Editar red del router" onClick={() => setEditando(true)}>
            <Pencil /> Editar
          </Button>
        )
      }
    >
      <div className="grid gap-2">
        {editando ? (
          <FormularioRouter dispositivoId={dispositivoId} router={r} alTerminar={() => setEditando(false)} />
        ) : !r.configurado ? (
          <div className="grid gap-2 rounded-md border border-dashed p-2">
            <p className="text-xs text-muted-foreground">Este router todavía no entrega IP a los equipos conectados a él.</p>
            {puede && r.sugerencia && (
              <>
                <Button size="sm" disabled={cambiar.isPending} onClick={() => activar(r.sugerencia!)}>
                  Activar DHCP
                </Button>
                <p className="text-xs text-muted-foreground">
                  Red {r.sugerencia.ip_lan.replace(/\d+$/, '0')}/24, router en {r.sugerencia.ip_lan}, entrega de .{ultimo(r.sugerencia.dhcp_inicio)} a .
                  {ultimo(r.sugerencia.dhcp_fin)}.{' '}
                  <button type="button" className="text-primary underline-offset-2 hover:underline" onClick={() => setEditando(true)}>
                    Elegir otros valores
                  </button>
                </p>
              </>
            )}
          </div>
        ) : (
          <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 [&>dd]:text-right">
            <dt className="text-muted-foreground">IP del router</dt>
            <dd className="font-mono">
              {r.ip_lan}/{r.prefijo_lan}
            </dd>
            <dt className="text-muted-foreground">DHCP</dt>
            <dd className="font-mono">{r.dhcp_activo ? `${r.dhcp_inicio} – ${r.dhcp_fin}` : 'Apagado'}</dd>
            <dt className="text-muted-foreground">DNS</dt>
            <dd className="font-mono">{r.dns ?? r.ip_lan}</dd>
            <dt className="text-muted-foreground">Puerto WAN</dt>
            <dd>{r.interfaces.find((i) => i.id === r.interfaz_wan_id)?.nombre ?? '—'}</dd>
            <dt className="text-muted-foreground">Internet</dt>
            <dd>{r.salida_internet ? 'Conectado al proveedor' : 'Por otro router'}</dd>
          </dl>
        )}
        {r.configurado && !editando && <RedIpv6 dispositivoId={dispositivoId} router={r} puede={puede} />}
        {r.configurado && r.dhcp_activo && (
          <details className="text-xs" open={r.concesiones.length > 0 && r.concesiones.length <= 6}>
            <summary className="cursor-pointer text-muted-foreground">
              {r.concesiones.length} {r.concesiones.length === 1 ? 'equipo recibió IP' : 'equipos recibieron IP'}
            </summary>
            <ul className="mt-1 grid gap-0.5">
              {r.concesiones.map((c) => (
                <li key={c.dispositivo_id} className="flex justify-between gap-2">
                  <span className="truncate">{c.dispositivo}</span>
                  <span className="font-mono">{c.ip}</span>
                </li>
              ))}
            </ul>
          </details>
        )}
      </div>
    </TarjetaPanel>
  )
}

function FormularioRouter({ dispositivoId, router: r, alTerminar }: { dispositivoId: number; router: ConfiguracionRouter; alTerminar: () => void }) {
  const cambiar = useCambiarIp()
  const base = r.sugerencia
  const [datos, setDatos] = useState<DatosRouter>({
    interfaz_wan_id: r.interfaz_wan_id,
    ip_lan: r.ip_lan ?? base?.ip_lan ?? '192.168.1.1',
    prefijo_lan: r.prefijo_lan ?? base?.prefijo_lan ?? 24,
    dhcp_activo: r.configurado ? r.dhcp_activo : true,
    dhcp_inicio: r.dhcp_inicio ?? base?.dhcp_inicio ?? null,
    dhcp_fin: r.dhcp_fin ?? base?.dhcp_fin ?? null,
    dns: r.dns,
    salida_internet: r.salida_internet,
  })
  const [error, setError] = useState<Record<string, string>>({})
  const poner = <K extends keyof DatosRouter>(k: K, v: DatosRouter[K]) => setDatos((d) => ({ ...d, [k]: v }))

  /** Al cambiar la IP del router, el rango DHCP se mueve a la misma red. */
  function cambiarLan(ip: string) {
    setDatos((d) => {
      const valida = /^\d{1,3}(\.\d{1,3}){3}$/.test(ip.trim())
      return valida && d.prefijo_lan >= 24
        ? { ...d, ip_lan: ip, dhcp_inicio: moverARed(d.dhcp_inicio, ip), dhcp_fin: moverARed(d.dhcp_fin, ip) }
        : { ...d, ip_lan: ip }
    })
  }

  function guardar(ev: React.FormEvent) {
    ev.preventDefault()
    const enviar = {
      ...datos,
      ip_lan: datos.ip_lan.trim(),
      dhcp_inicio: datos.dhcp_activo ? datos.dhcp_inicio?.trim() || null : null,
      dhcp_fin: datos.dhcp_activo ? datos.dhcp_fin?.trim() || null : null,
      dns: datos.dns?.trim() || null,
    }
    cambiar.mutate(
      { accion: 'router', dispositivoId, datos: enviar },
      {
        onSuccess: () => {
          toast.success('Red del router guardada.')
          alTerminar()
        },
        onError: (err) => setError(errores(err)),
      },
    )
  }

  const campoIp = (k: 'ip_lan' | 'dhcp_inicio' | 'dhcp_fin' | 'dns', etiqueta: string, alCambiar: (v: string) => void, ejemplo?: string) => (
    <div className="grid gap-1">
      <Label htmlFor={`router-${k}-${dispositivoId}`}>{etiqueta}</Label>
      <Input
        id={`router-${k}-${dispositivoId}`}
        className="h-8 font-mono"
        placeholder={ejemplo}
        value={datos[k] ?? ''}
        onChange={(ev) => alCambiar(ev.target.value)}
        aria-invalid={!!error[k]}
      />
      {error[k] && <p className="text-xs text-destructive">{error[k]}</p>}
    </div>
  )

  return (
    <form className="grid gap-2 rounded-md border p-2" onSubmit={guardar}>
      <ElegirRed
        id={`router-red-${dispositivoId}`}
        ipLan={datos.ip_lan}
        alElegir={({ ip_lan, prefijo_lan, dhcp_inicio, dhcp_fin }) => setDatos((d) => ({ ...d, ip_lan, prefijo_lan, dhcp_inicio, dhcp_fin }))}
      />
      {campoIp('ip_lan', 'IP del router (puerta de enlace)', cambiarLan)}
      <CampoSeleccion
        id={`router-mascara-${dispositivoId}`}
        etiqueta="Máscara"
        items={MASCARAS}
        valor={String(datos.prefijo_lan)}
        alCambiar={(v) => poner('prefijo_lan', Number(v))}
        error={error.prefijo_lan}
      />
      <Label className="flex items-center gap-2 font-normal">
        <Checkbox checked={datos.dhcp_activo} onCheckedChange={(v) => poner('dhcp_activo', !!v)} /> Entregar IP por DHCP
      </Label>
      {datos.dhcp_activo && (
        <div className="grid grid-cols-2 gap-2">
          {campoIp('dhcp_inicio', 'Desde', (v) => poner('dhcp_inicio', v))}
          {campoIp('dhcp_fin', 'Hasta', (v) => poner('dhcp_fin', v))}
        </div>
      )}
      {campoIp('dns', 'DNS para los equipos (opcional)', (v) => poner('dns', v), 'El mismo router')}
      {r.interfaces.length > 1 && (
        <CampoSeleccion
          id={`router-wan-${dispositivoId}`}
          etiqueta="Puerto WAN (hacia internet u otro router)"
          items={r.interfaces.map((i) => ({ value: String(i.id), label: i.nombre }))}
          valor={datos.interfaz_wan_id ? String(datos.interfaz_wan_id) : null}
          alCambiar={(v) => poner('interfaz_wan_id', Number(v))}
          error={error.interfaz_wan_id}
        />
      )}
      <Label className="flex items-center gap-2 font-normal">
        <Checkbox checked={datos.salida_internet} onCheckedChange={(v) => poner('salida_internet', !!v)} /> Su WAN llega al proveedor de internet
      </Label>
      {error.general && <p className="text-xs text-destructive">{error.general}</p>}
      <div className="flex gap-2">
        <Button size="sm" type="submit" disabled={cambiar.isPending || !datos.ip_lan.trim()}>
          {cambiar.isPending ? 'Guardando…' : 'Guardar'}
        </Button>
        <Button size="sm" type="button" variant="ghost" onClick={alTerminar}>
          Cancelar
        </Button>
      </div>
    </form>
  )
}
