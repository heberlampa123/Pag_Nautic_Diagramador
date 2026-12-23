import { useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useConfigurarPuerto, useVlans } from '../hooks'
import type { ModoPuerto, VlanPuerto, VlanRegistrada } from '../tipos'

export interface PuertoConVlan {
  dispositivo: { id: number; nombre: string }
  id: number
  nombre: string
  vlan: VlanPuerto | null
}

const MODOS: { valor: ModoPuerto | null; texto: string; ayuda: string }[] = [
  { valor: null, texto: 'Sin VLAN', ayuda: 'Puerto sin configurar.' },
  { valor: 'acceso', texto: 'Acceso', ayuda: 'Una sola VLAN: para PC, impresoras o teléfonos.' },
  { valor: 'troncal', texto: 'Troncal', ayuda: 'Varias VLAN por el mismo cable: entre switches, hacia el router o un AP.' },
]

/** VLAN de un puerto de switch, router o AP: el cable conectado toma su color. */
export function DialogoVlanPuerto({ puerto, alCerrar }: { puerto: PuertoConVlan | null; alCerrar: () => void }) {
  return (
    <Dialog open={!!puerto} onOpenChange={(abierto) => !abierto && alCerrar()} disablePointerDismissal>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>VLAN del puerto {puerto?.nombre}</DialogTitle>
          <DialogDescription>{puerto?.dispositivo.nombre}</DialogDescription>
        </DialogHeader>
        {puerto && <Formulario key={puerto.id} puerto={puerto} alCerrar={alCerrar} />}
      </DialogContent>
    </Dialog>
  )
}

function Formulario({ puerto, alCerrar }: { puerto: PuertoConVlan; alCerrar: () => void }) {
  const { data: vlans, isPending } = useVlans()
  const [modo, setModo] = useState<ModoPuerto | null>(puerto.vlan?.modo ?? 'acceso')
  const [acceso, setAcceso] = useState<number | null>(puerto.vlan?.acceso?.id ?? null)
  const [permitidas, setPermitidas] = useState<number[]>(puerto.vlan?.permitidas.map((v) => v.id) ?? [])
  const [nativaElegida, setNativa] = useState<number | null>(puerto.vlan?.nativa?.id ?? null)
  const guardado = useConfigurarPuerto()
  const errores = guardado.error ? leerErrores(guardado.error) : null
  // La 1 es la de los puertos sin configurar: con otra nativa, esos equipos dejarían de pasar por el troncal.
  const nativa = nativaElegida ?? vlans?.find((v) => v.numero === 1)?.id ?? vlans?.find((v) => /nativa/i.test(v.nombre))?.id ?? null
  const variosDominios = new Set(vlans?.map((v) => v.dominio.id)).size > 1
  const texto = (v: VlanRegistrada) => `${v.numero} · ${v.nombre}${variosDominios ? ` (${v.dominio.nombre})` : ''}`

  const guardar = () =>
    guardado.mutate(
      {
        dispositivoId: puerto.dispositivo.id,
        interfazId: puerto.id,
        datos:
          modo === 'acceso'
            ? { modo_puerto: modo, vlan_acceso_id: acceso }
            : modo === 'troncal'
              ? { modo_puerto: modo, vlan_nativa_id: nativa, vlans: permitidas }
              : { modo_puerto: null },
      },
      {
        onSuccess: () => {
          toast.success(`VLAN de ${puerto.nombre} guardada.`)
          alCerrar()
        },
      },
    )

  if (isPending) return <p className="text-sm text-muted-foreground">Cargando…</p>
  return (
    <>
      <div className="grid grid-cols-[minmax(0,1fr)] gap-4">
        <div className="grid gap-1.5">
          <div className="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1" role="group" aria-label="Modo del puerto">
            {MODOS.map((m) => (
              <button
                key={m.texto}
                type="button"
                aria-pressed={m.valor === modo}
                onClick={() => setModo(m.valor)}
                className={`h-8 cursor-pointer rounded-md text-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50 ${
                  m.valor === modo ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'
                }`}
              >
                {m.texto}
              </button>
            ))}
          </div>
          <p className="text-xs text-muted-foreground">{MODOS.find((m) => m.valor === modo)?.ayuda}</p>
        </div>
        {modo && !vlans?.length && <p className="text-sm text-muted-foreground">Todavía no hay VLAN: créelas con el botón «VLAN» del diagrama.</p>}
        {modo && !!vlans?.length && (
          <ul className="max-h-60 divide-y overflow-auto rounded-xl border bg-card">
            {vlans.map((v) => {
              const marcada = modo === 'acceso' ? acceso === v.id : permitidas.includes(v.id)
              return (
                <li key={v.id}>
                  <Label className={`flex min-h-9 cursor-pointer items-center gap-3 px-3 py-1.5 font-normal hover:bg-primary/5 ${marcada ? 'bg-primary/5' : ''}`}>
                    {modo === 'acceso' ? (
                      <input type="radio" name="vlan-acceso" className="size-4 accent-primary" checked={marcada} onChange={() => setAcceso(v.id)} />
                    ) : (
                      <Checkbox checked={marcada} onCheckedChange={(si) => setPermitidas((p) => (si ? [...p, v.id] : p.filter((x) => x !== v.id)))} />
                    )}
                    <span className="size-3.5 shrink-0 rounded" style={{ background: v.color }} aria-hidden />
                    <span className="min-w-0 truncate">{texto(v)}</span>
                  </Label>
                </li>
              )
            })}
          </ul>
        )}
        {modo === 'troncal' && !!vlans?.length && (
          <CampoSeleccion
            id="vlan-nativa"
            etiqueta="VLAN nativa (tráfico sin etiqueta)"
            items={vlans.map((v) => ({ value: String(v.id), label: texto(v) }))}
            valor={nativa ? String(nativa) : null}
            alCambiar={(v) => setNativa(Number(v))}
            error={errores?.campos.vlan_nativa_id}
          />
        )}
        {[errores?.general, errores?.campos.modo_puerto, errores?.campos.vlan_acceso_id, errores?.campos.vlans].filter(Boolean).map((m) => (
          <p key={m} className="text-sm text-destructive">
            {m}
          </p>
        ))}
      </div>
      <DialogFooter>
        <Button variant="outline" onClick={alCerrar}>
          Cancelar
        </Button>
        <Button disabled={guardado.isPending || (modo !== null && !vlans?.length)} onClick={guardar}>
          Guardar
        </Button>
      </DialogFooter>
    </>
  )
}
