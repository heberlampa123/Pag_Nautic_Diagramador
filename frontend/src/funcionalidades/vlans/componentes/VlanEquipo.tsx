import { useState } from 'react'
import { AlertTriangle, ArrowRight, Tags, Wrench } from 'lucide-react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { TarjetaPanel } from '@/componentes/comunes/TarjetaPanel'
import { Button } from '@/componentes/ui/button'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import type { EstadoIp } from '@/funcionalidades/topologia/tipos'
import { useAsignarVlan, usePlanVlan, useVlans } from '../hooks'
import { nombreVlan, type PedidoVlan } from '../tipos'

const SIN_VLAN = '0'

/** Dueño del puerto, para el título: «VLAN del puerto del switch». */
const DUENO: Record<string, string> = { switch: ' del switch', router: ' del router', access_point: ' del access point' }

/**
 * VLAN del puerto donde está conectado el equipo (no es del equipo). Se elige aquí y el sistema dice qué puertos cambia para que funcione; nada se guarda hasta aplicar.
 * Por Wi-Fi es la de su red. Si la VLAN no llega al router, se habilita el camino con un botón.
 */
export function VlanEquipo({ dispositivoId, estado: e }: { dispositivoId: number; estado: EstadoIp }) {
  const [pedido, setPedido] = useState<PedidoVlan | null>(null)
  const enSwitch = !!e.conectado_a
  const { data: vlans } = useVlans(e.puede_configurar && enSwitch)
  const opciones = vlans?.filter((v) => v.numero !== 1) ?? []
  const elegida = pedido && 'vlanId' in pedido ? pedido.vlanId : (e.vlan?.id ?? null)

  return (
    <TarjetaPanel titulo={e.conectado_a ? `VLAN del puerto${DUENO[e.conectado_a.tipo] ?? ''}` : 'VLAN'} icono={Tags}>
      <div className="grid grid-cols-[minmax(0,1fr)] gap-2">
        <div className="flex items-center gap-2">
          {e.vlan && <span className="size-3.5 shrink-0 rounded" style={{ background: e.vlan.color }} aria-hidden />}
          <span className="min-w-0 truncate font-medium">{e.vlan ? nombreVlan(e.vlan) : 'Sin VLAN (red local)'}</span>
        </div>
        {e.conectado_a && (
          <p className="text-xs text-muted-foreground">
            <span className="font-medium text-foreground">{e.conectado_a.puerto}</span> de {e.conectado_a.equipo}, donde está conectado este equipo
          </p>
        )}
        {e.por_wifi && <p className="text-xs text-muted-foreground">Es la de su red Wi-Fi: se cambia en el equipo que la emite.</p>}
        {!e.conectado && <p className="text-xs text-muted-foreground">Conéctelo a un switch: la VLAN se asigna en el puerto del switch.</p>}
        {e.puede_configurar && enSwitch && vlans?.length === 0 && (
          <p className="text-xs text-muted-foreground">Todavía no hay VLAN: créelas con el botón «VLAN» de la topología.</p>
        )}
        {e.puede_configurar && enSwitch && opciones.length > 0 && (
          <CampoSeleccion
            id={`vlan-equipo-${dispositivoId}`}
            etiqueta="VLAN de este puerto"
            items={[{ value: SIN_VLAN, label: 'Sin VLAN (red local)' }, ...opciones.map((v) => ({ value: String(v.id), label: `${v.numero} · ${v.nombre}` }))]}
            valor={String(elegida ?? SIN_VLAN)}
            alCambiar={(v) => setPedido(Number(v) === (e.vlan?.id ?? 0) ? null : { vlanId: Number(v) || null })}
          />
        )}
        {e.puede_configurar && e.vlan_cortada && !pedido && (
          <Button size="sm" variant="outline" onClick={() => setPedido({ reparar: true })}>
            <Wrench /> Arreglar el camino al router
          </Button>
        )}
        {pedido && <Plan key={JSON.stringify(pedido)} dispositivoId={dispositivoId} pedido={pedido} alTerminar={() => setPedido(null)} />}
      </div>
    </TarjetaPanel>
  )
}

/** Lo que va a cambiar, equipo por equipo, antes de aplicarlo. */
function Plan({ dispositivoId, pedido, alTerminar }: { dispositivoId: number; pedido: PedidoVlan; alTerminar: () => void }) {
  const { data: plan, error, isPending } = usePlanVlan(dispositivoId, pedido)
  const asignar = useAsignarVlan()
  if (isPending) return <p className="text-xs text-muted-foreground">Revisando el camino hasta el router…</p>
  if (error) return <p className="text-xs text-destructive">{mensajeError(error)}</p>

  const aplicar = () =>
    asignar.mutate(
      { dispositivoId, pedido },
      {
        onSuccess: (e) => {
          toast.success(e?.origen === 'dhcp' ? `${e.vlan ? nombreVlan(e.vlan) : 'Sin VLAN'}: su IP ahora es ${e.ip}.` : 'VLAN aplicada.')
          alTerminar()
        },
        onError: (err) => toast.error(mensajeError(err)),
      },
    )

  return (
    <div className="grid grid-cols-[minmax(0,1fr)] gap-2 rounded-md border bg-muted/40 p-2 text-xs">
      <p className="font-medium">{plan.cambios.length ? 'Se va a configurar:' : 'No hay nada que cambiar.'}</p>
      {plan.cambios.length > 0 && (
        <ul className="grid gap-1.5">
          {plan.cambios.map((c) => (
            <li key={c.equipo + c.detalle} className="flex gap-1.5">
              <ArrowRight className="mt-0.5 size-3 shrink-0 text-primary" aria-hidden />
              <span className="min-w-0 break-words">
                <span className="font-medium">{c.equipo}</span> · {c.detalle}
              </span>
            </li>
          ))}
        </ul>
      )}
      {plan.avisos.map((a) => (
        <p key={a} className="flex gap-1 text-amber-700 dark:text-amber-400">
          <AlertTriangle className="mt-0.5 size-3.5 shrink-0" aria-hidden /> {a}
        </p>
      ))}
      <div className="flex gap-2">
        {plan.cambios.length > 0 && (
          <Button size="sm" disabled={asignar.isPending} onClick={aplicar}>
            {asignar.isPending ? 'Aplicando…' : 'Aplicar'}
          </Button>
        )}
        <Button size="sm" variant="ghost" onClick={alTerminar}>
          Cancelar
        </Button>
      </div>
    </div>
  )
}
