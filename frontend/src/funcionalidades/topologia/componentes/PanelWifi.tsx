import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { contar } from '@/lib/textos'
import { useState } from 'react'
import { isAxiosError } from 'axios'
import { Lock, Pencil, Trash2, Wifi, WifiOff } from 'lucide-react'
import { toast } from 'sonner'
import { CampoPassword } from '@/componentes/comunes/CampoPassword'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { TarjetaPanel } from '@/componentes/comunes/TarjetaPanel'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { useVlans } from '@/funcionalidades/vlans/hooks'
import { claveRedWifi } from '../api'
import { useCambiarWifi, useWifi } from '../hooks'
import type { DatosRedWifi, RedWifi } from '../tipos'

const SEGURIDAD = [
  { value: 'wpa2', label: 'WPA2-Personal' },
  { value: 'wpa3', label: 'WPA3-Personal' },
  { value: 'abierta', label: 'Abierta (sin clave)' },
]
const BANDAS = [
  { value: '2.4', label: '2.4 GHz' },
  { value: '5', label: '5 GHz' },
]
const NOMBRE_SEGURIDAD = { wpa2: 'WPA2', wpa3: 'WPA3', abierta: 'Abierta' } as const

function errores(err: unknown): Record<string, string> {
  if (isAxiosError(err) && err.response?.status === 422) {
    const lista = (err.response.data?.errors ?? {}) as Record<string, string[]>
    return Object.fromEntries(Object.entries(lista).map(([k, v]) => [k, v[0]]))
  }
  return { general: mensajeError(err) }
}

const resumen = (r: RedWifi) => `${NOMBRE_SEGURIDAD[r.seguridad]} · ${r.banda} GHz${r.canal ? ` · canal ${r.canal}` : ''}${r.vlan ? ` · VLAN ${r.vlan.numero}` : ''}`

/**
 * Wi-Fi del equipo elegido. En un router o AP se configuran sus redes (SSID, seguridad, clave, banda, canal);
 * en una laptop u otro equipo con interfaz inalámbrica se elige una red de su piso y se conecta con la clave.
 */
export function PanelWifi({ dispositivoId }: { dispositivoId: number }) {
  const { data } = useWifi(dispositivoId)
  if (!data || (!data.emisor && !data.cliente)) return null
  return (
    <TarjetaPanel titulo="Wi-Fi" icono={Wifi}>
      {data.emisor ? (
        <RedesEmisor dispositivoId={dispositivoId} redes={data.redes} puede={data.puede_configurar} />
      ) : (
        <ConexionCliente dispositivoId={dispositivoId} estado={data} />
      )}
    </TarjetaPanel>
  )
}

function RedesEmisor({ dispositivoId, redes, puede }: { dispositivoId: number; redes: RedWifi[]; puede: boolean }) {
  const cambiar = useCambiarWifi()
  /** null: ninguna; 0: red nueva; id: la red que se edita. */
  const [editando, setEditando] = useState<number | null>(null)

  if (editando !== null) {
    return <FormularioRed dispositivoId={dispositivoId} red={redes.find((r) => r.id === editando) ?? null} alTerminar={() => setEditando(null)} />
  }
  return (
    <div className="grid gap-2">
      {redes.length === 0 && <p className="text-xs text-muted-foreground">No emite ninguna red.</p>}
      {redes.map((r) => (
        <div key={r.id} className={`rounded-md border p-2 ${r.activa ? '' : 'opacity-60'}`}>
          <div className="flex items-start justify-between gap-2">
            <div className="min-w-0">
              <p className="flex items-center gap-1 truncate font-medium">
                {r.seguridad !== 'abierta' && <Lock className="size-3 shrink-0" aria-label="Protegida" />}
                {r.ssid}
              </p>
              <p className="text-xs text-muted-foreground">{resumen(r)}</p>
              <p className="text-xs text-muted-foreground">
                {r.activa ? `${contar(r.clientes, 'equipo conectado', 'equipos conectados')}` : 'Desactivada'}
              </p>
            </div>
            {puede && (
              <div className="flex shrink-0">
                <Button variant="ghost" size="icon-sm" aria-label={`Editar ${r.ssid}`} onClick={() => setEditando(r.id)}>
                  <Pencil />
                </Button>
                <Confirmacion
                  disparador={
                    <Button variant="ghost" size="icon-sm" className="text-muted-foreground hover:text-destructive" title="Eliminar" aria-label={`Eliminar ${r.ssid}`} disabled={cambiar.isPending} />
                  }
                  titulo={`Eliminar «${r.ssid}»`}
                  descripcion={r.clientes ? `Se desconecta${r.clientes === 1 ? '' : 'n'} ${contar(r.clientes, 'equipo', 'equipos')} de esta red Wi-Fi.` : 'Ningún equipo está conectado a esta red Wi-Fi.'}
                  confirmar="Eliminar"
                  peligroso
                  alConfirmar={() =>
                    cambiar.mutate(
                      { accion: 'eliminar', redId: r.id },
                      { onSuccess: () => toast.success(`Red ${r.ssid} eliminada.`), onError: (e) => toast.error(mensajeError(e)) },
                    )
                  }
                >
                  <Trash2 />
                </Confirmacion>
              </div>
            )}
          </div>
        </div>
      ))}
      {puede && (
        <Button size="sm" variant="outline" onClick={() => setEditando(0)}>
          Agregar red
        </Button>
      )}
    </div>
  )
}

function FormularioRed({ dispositivoId, red, alTerminar }: { dispositivoId: number; red: RedWifi | null; alTerminar: () => void }) {
  const cambiar = useCambiarWifi()
  const { data: vlans } = useVlans()
  const [datos, setDatos] = useState<DatosRedWifi>({
    ssid: red?.ssid ?? '',
    seguridad: red?.seguridad ?? 'wpa2',
    clave: '',
    banda: red?.banda ?? '2.4',
    canal: red?.canal ?? null,
    vlan_id: red?.vlan?.id ?? null,
    activa: red?.activa ?? true,
  })
  const [error, setError] = useState<Record<string, string>>({})
  const poner = <K extends keyof DatosRedWifi>(k: K, v: DatosRedWifi[K]) => setDatos((d) => ({ ...d, [k]: v }))
  const protegida = datos.seguridad !== 'abierta'

  function guardar(e: React.FormEvent) {
    e.preventDefault()
    const enviar = { ...datos, ssid: datos.ssid.trim(), clave: protegida && datos.clave ? datos.clave : null }
    cambiar.mutate(red ? { accion: 'editar', redId: red.id, datos: enviar } : { accion: 'crear', dispositivoId, datos: enviar }, {
      onSuccess: () => {
        toast.success(red ? `Red ${enviar.ssid} guardada.` : `Red ${enviar.ssid} creada.`)
        alTerminar()
      },
      onError: (err) => setError(errores(err)),
    })
  }

  return (
    <form className="grid gap-3" onSubmit={guardar}>
      <div className="grid gap-1">
        <Label htmlFor="wifi-ssid">Nombre de la red (SSID)</Label>
        <Input id="wifi-ssid" className="h-8" maxLength={32} value={datos.ssid} onChange={(e) => poner('ssid', e.target.value)} aria-invalid={!!error.ssid} />
        {error.ssid && <p className="text-xs text-destructive">{error.ssid}</p>}
      </div>
      <CampoSeleccion
        id="wifi-seguridad"
        etiqueta="Seguridad"
        items={SEGURIDAD}
        valor={datos.seguridad}
        alCambiar={(v) => poner('seguridad', v as DatosRedWifi['seguridad'])}
      />
      {protegida && (
        <div className="grid gap-1">
          <Label htmlFor="wifi-clave">Clave</Label>
          <div className="flex gap-2">
            <Input
              id="wifi-clave"
              className="h-8"
              type="text"
              autoComplete="off"
              maxLength={63}
              placeholder={red?.tiene_clave ? 'Sin cambios' : 'Entre 8 y 63 caracteres'}
              value={datos.clave ?? ''}
              onChange={(e) => poner('clave', e.target.value)}
              aria-invalid={!!error.clave}
            />
            {red?.tiene_clave && (
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => claveRedWifi(red.id).then((c) => poner('clave', c ?? ''), (e) => toast.error(mensajeError(e)))}
              >
                Ver
              </Button>
            )}
          </div>
          {error.clave && <p className="text-xs text-destructive">{error.clave}</p>}
          {red && <p className="text-xs text-muted-foreground">Cambiar la clave o la seguridad desconecta a los equipos.</p>}
        </div>
      )}
      <div className="grid grid-cols-2 gap-2">
        <CampoSeleccion id="wifi-banda" etiqueta="Banda" items={BANDAS} valor={datos.banda} alCambiar={(v) => poner('banda', v as DatosRedWifi['banda'])} />
        <div className="grid gap-2">
          <Label htmlFor="wifi-canal">Canal</Label>
          <Input
            id="wifi-canal"
            className="h-8"
            type="number"
            min={1}
            max={165}
            placeholder="Auto"
            value={datos.canal ?? ''}
            onChange={(e) => poner('canal', e.target.value ? Number(e.target.value) : null)}
            aria-invalid={!!error.canal}
          />
        </div>
      </div>
      {error.canal && <p className="text-xs text-destructive">{error.canal}</p>}
      {!!vlans?.length && (
        <CampoSeleccion
          id="wifi-vlan"
          etiqueta="VLAN de sus equipos"
          items={[
            { value: '0', label: 'Sin VLAN (la red local)' },
            ...vlans.filter((v) => v.numero !== 1).map((v) => ({ value: String(v.id), label: `${v.numero} · ${v.nombre}` })),
          ]}
          valor={String(datos.vlan_id ?? 0)}
          alCambiar={(v) => poner('vlan_id', Number(v) || null)}
          error={error.vlan_id}
        />
      )}
      <Label className="flex items-center gap-2 font-normal">
        <Checkbox checked={datos.activa} onCheckedChange={(v) => poner('activa', !!v)} /> Red activa
      </Label>
      {error.general && <p className="text-xs text-destructive">{error.general}</p>}
      <div className="flex gap-2">
        <Button size="sm" type="submit" disabled={cambiar.isPending || !datos.ssid.trim()}>
          {cambiar.isPending ? 'Guardando…' : 'Guardar'}
        </Button>
        <Button size="sm" type="button" variant="ghost" onClick={alTerminar}>
          Cancelar
        </Button>
      </div>
    </form>
  )
}

function ConexionCliente({ dispositivoId, estado }: { dispositivoId: number; estado: NonNullable<ReturnType<typeof useWifi>['data']> }) {
  const cambiar = useCambiarWifi()
  /** Red elegida para conectarse (se pide la clave si es protegida). */
  const [elegida, setElegida] = useState<RedWifi | null>(null)
  const [clave, setClave] = useState('')
  const [error, setError] = useState<string | null>(null)
  const { conexion, disponibles, puede_configurar: puede } = estado

  function conectar(red: RedWifi, conClave: string | null) {
    cambiar.mutate(
      { accion: 'conectar', dispositivoId, redId: red.id, clave: conClave },
      {
        onSuccess: () => {
          toast.success(`Conectado a ${red.ssid}.`)
          setElegida(null)
          setClave('')
          setError(null)
        },
        onError: (err) => {
          const e = errores(err)
          setError(e.clave ?? e.red_id ?? e.general ?? 'No se pudo conectar.')
        },
      },
    )
  }

  return (
    <div className="grid gap-2">
      {conexion ? (
        <div className="rounded-md border p-2">
          <p className="flex items-center gap-1 font-medium">
            <Wifi className="size-3.5 text-green-600 dark:text-green-400" /> {conexion.red.ssid}
          </p>
          <p className="text-xs text-muted-foreground">
            Vía {conexion.red.emisor.nombre} · {conexion.interfaz}
          </p>
          {!conexion.en_alcance && <p className="text-xs text-amber-700 dark:text-amber-400">Fuera de alcance: el equipo ya no está en el piso de la red.</p>}
          {puede && (
            <Button
              size="sm"
              variant="outline"
              className="mt-2"
              disabled={cambiar.isPending}
              onClick={() =>
                cambiar.mutate(
                  { accion: 'desconectar', dispositivoId },
                  { onSuccess: () => toast.success('Desconectado.'), onError: (e) => toast.error(mensajeError(e)) },
                )
              }
            >
              <WifiOff /> Desconectar
            </Button>
          )}
        </div>
      ) : (
        <p className="text-xs text-muted-foreground">Sin conexión Wi-Fi.</p>
      )}
      {puede && (
        <>
          <p className="text-xs font-medium text-muted-foreground">Redes de este piso</p>
          {disponibles.length === 0 && <p className="text-xs text-muted-foreground">Ningún router o AP del piso emite Wi-Fi.</p>}
          {disponibles
            .filter((r) => r.id !== conexion?.red.id)
            .map((r) =>
              elegida?.id === r.id ? (
                <form
                  key={r.id}
                  className="grid gap-1 rounded-md border p-2"
                  onSubmit={(e) => {
                    e.preventDefault()
                    conectar(r, clave)
                  }}
                >
                  <Label htmlFor="wifi-conectar-clave">Clave de {r.ssid}</Label>
                  <CampoPassword
                    id="wifi-conectar-clave"
                    className="h-8"
                    autoFocus
                    value={clave}
                    onChange={(e) => setClave(e.target.value)}
                    aria-invalid={!!error}
                  />
                  {error && <p className="text-xs text-destructive">{error}</p>}
                  <div className="flex gap-2">
                    <Button size="sm" type="submit" disabled={cambiar.isPending || !clave}>
                      Conectar
                    </Button>
                    <Button size="sm" type="button" variant="ghost" onClick={() => setElegida(null)}>
                      Cancelar
                    </Button>
                  </div>
                </form>
              ) : (
                <button
                  key={r.id}
                  type="button"
                  className="flex items-center justify-between gap-2 rounded-md border p-2 text-left hover:bg-accent"
                  disabled={cambiar.isPending}
                  onClick={() => {
                    setError(null)
                    setClave('')
                    if (r.seguridad === 'abierta') conectar(r, null)
                    else setElegida(r)
                  }}
                >
                  <span className="min-w-0">
                    <span className="flex items-center gap-1 truncate font-medium">
                      {r.seguridad !== 'abierta' && <Lock className="size-3 shrink-0" aria-label="Protegida" />}
                      {r.ssid}
                    </span>
                    <span className="block text-xs text-muted-foreground">
                      {r.emisor.nombre} · {resumen(r)}
                    </span>
                  </span>
                  <span className="text-xs text-primary">Conectar</span>
                </button>
              ),
            )}
          {error && !elegida && <p className="text-xs text-destructive">{error}</p>}
        </>
      )}
    </div>
  )
}
