import { useState, type FormEvent } from 'react'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Confirmacion } from '@/componentes/comunes/Confirmacion'
import { Button } from '@/componentes/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { Label } from '@/componentes/ui/label'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores, mensajeError } from '@/funcionalidades/seguridad/errores'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { COLORES_VLAN } from '../colores'
import { useDominios, useEliminarVlan, useGuardarVlan, useVlans } from '../hooks'
import type { VlanRegistrada } from '../tipos'
import { PaletaColores } from './PaletaColores'

const usoVlan = (v: VlanRegistrada) =>
  [
    (v.puertos_count > 0 || v.nativa_count === 0) && (v.puertos_count === 1 ? '1 puerto' : `${v.puertos_count} puertos`),
    v.puertos_count > 0 && v.redes_count === 0 && v.numero !== 1 && 'sin red',
    v.nativa_count > 0 && `nativa en ${v.nativa_count}`,
  ]
    .filter(Boolean)
    .join(' · ')

/** VLAN de la institución con su color: se crean, editan y eliminan sin salir del diagrama. */
export function DialogoVlans({ abierto, alCerrar }: { abierto: boolean; alCerrar: () => void }) {
  const { data: vlans, isPending, isError } = useVlans(abierto)
  const [editada, setEditada] = useState<VlanRegistrada | 'nueva' | null>(null)
  const eliminar = useEliminarVlan()
  const puede = useTienePermiso()('direccionamiento.gestionar')
  const variosDominios = new Set(vlans?.map((v) => v.dominio.id)).size > 1
  const cerrar = () => {
    setEditada(null)
    alCerrar()
  }

  return (
    <Dialog open={abierto} onOpenChange={(a) => !a && cerrar()} disablePointerDismissal>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{editada === 'nueva' ? 'Registrar VLAN' : editada ? `Editar VLAN ${editada.numero}` : 'VLAN'}</DialogTitle>
          <DialogDescription>Cada VLAN es una red aparte sobre los mismos switches. Se asigna desde el equipo, en su pestaña «Red».</DialogDescription>
        </DialogHeader>
        {editada ? (
          <FormularioVlan key={editada === 'nueva' ? 0 : editada.id} vlan={editada === 'nueva' ? null : editada} usadas={vlans ?? []} alTerminar={() => setEditada(null)} />
        ) : (
          <div className="grid grid-cols-[minmax(0,1fr)] gap-3">
            {isPending && <p className="text-sm text-muted-foreground">Cargando…</p>}
            {isError && <p className="text-sm text-destructive">No se pudieron cargar las VLAN.</p>}
            {vlans?.length === 0 && <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">Todavía no hay VLAN.</p>}
            {!!vlans?.length && (
              <ul className="max-h-[50vh] divide-y overflow-auto rounded-xl border bg-card">
                {vlans.map((v) => (
                  <li key={v.id} className="relative flex min-h-11 items-center gap-3 px-3 py-1.5 text-sm hover:bg-primary/5">
                    {puede && (
                      <button
                        type="button"
                        aria-label={`Editar VLAN ${v.numero} ${v.nombre}`}
                        onClick={() => setEditada(v)}
                        className="absolute inset-0 cursor-pointer outline-none focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                      />
                    )}
                    <span className="size-4 shrink-0 rounded" style={{ background: v.color }} aria-hidden />
                    <span className="w-10 shrink-0 font-mono tabular-nums">{v.numero}</span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-medium">{v.nombre}</span>
                      {variosDominios && <span className="block truncate text-xs text-muted-foreground">{v.dominio.nombre}</span>}
                    </span>
                    <span className="text-xs text-muted-foreground">{usoVlan(v)}</span>
                    {puede && <Pencil className="size-3.5 shrink-0 text-muted-foreground" aria-hidden />}
                    {puede && v.puertos_count === 0 && v.nativa_count === 0 && v.subredes_count === 0 && v.redes_count === 0 && v.wifi_count === 0 && (
                      <Confirmacion
                        disparador={<Button variant="ghost" size="icon-sm" className="relative z-10 text-muted-foreground hover:text-destructive" title="Eliminar" aria-label={`Eliminar VLAN ${v.numero}`} />}
                        titulo={`Eliminar «VLAN ${v.numero} ${v.nombre}»`}
                        descripcion="Ningún puerto la usa."
                        confirmar="Eliminar"
                        peligroso
                        alConfirmar={() =>
                          eliminar.mutate(v.id, {
                            onSuccess: () => toast.success(`VLAN ${v.numero} eliminada.`),
                            onError: (e) => toast.error(mensajeError(e)),
                          })
                        }
                      >
                        <Trash2 />
                      </Confirmacion>
                    )}
                  </li>
                ))}
              </ul>
            )}
            {puede && (
              <Button variant="outline" className="justify-self-start" onClick={() => setEditada('nueva')}>
                <Plus /> Registrar VLAN
              </Button>
            )}
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}

function FormularioVlan({ vlan, usadas, alTerminar }: { vlan: VlanRegistrada | null; usadas: VlanRegistrada[]; alTerminar: () => void }) {
  const { data: dominios } = useDominios(!vlan)
  const [dominio, setDominio] = useState<number | null>(null)
  const [numero, setNumero] = useState(vlan ? String(vlan.numero) : '')
  const [nombre, setNombre] = useState(vlan?.nombre ?? '')
  const [color, setColor] = useState(() => vlan?.color ?? COLORES_VLAN.find((c) => !usadas.some((v) => v.color === c)) ?? COLORES_VLAN[0])
  const guardado = useGuardarVlan()
  const errores = guardado.error ? leerErrores(guardado.error) : null
  // El dominio por defecto viene primero; solo se pregunta si hay más de uno.
  const elegido = dominio ?? dominios?.[0]?.id
  const repetida = usadas.find((v) => v.color === color && v.id !== vlan?.id)

  function enviar(e: FormEvent) {
    e.preventDefault()
    guardado.mutate(
      { id: vlan?.id ?? null, datos: { ...(vlan ? {} : { dominio_direccionamiento_id: elegido }), numero: Number(numero), nombre: nombre.trim(), color } },
      {
        onSuccess: (v) => {
          toast.success(`VLAN ${v.numero} ${v.nombre} guardada.`)
          alTerminar()
        },
      },
    )
  }

  return (
    <form onSubmit={enviar} className="grid gap-4" noValidate>
      {!vlan && dominios && dominios.length > 1 && (
        <CampoSeleccion
          id="dominio-vlan"
          etiqueta="Dominio"
          items={dominios.map((d) => ({ value: String(d.id), label: d.nombre }))}
          valor={String(elegido)}
          alCambiar={(v) => setDominio(Number(v))}
          error={errores?.campos.dominio_direccionamiento_id}
        />
      )}
      <div className="grid items-start gap-3 sm:grid-cols-[7rem_minmax(0,1fr)]">
        <CampoFormulario id="numero-vlan" etiqueta="Número" inputMode="numeric" placeholder="30" value={numero} onChange={(e) => setNumero(e.target.value.replace(/\D/g, ''))} error={errores?.campos.numero} />
        <CampoFormulario id="nombre-vlan" etiqueta="Nombre" placeholder="UTIC" maxLength={100} value={nombre} onChange={(e) => setNombre(e.target.value)} error={errores?.campos.nombre} />
      </div>
      <div className="grid gap-2">
        <Label>Color de sus cables</Label>
        <PaletaColores colores={COLORES_VLAN} valor={color} alElegir={setColor} />
        {repetida && <p className="text-xs text-amber-600 dark:text-amber-400">La VLAN {repetida.numero} ya usa este color: sus cables se verán iguales.</p>}
        {errores?.campos.color && <p className="text-sm text-destructive">{errores.campos.color}</p>}
      </div>
      {errores?.general && <p className="text-sm text-destructive">{errores.general}</p>}
      <div className="flex justify-end gap-2">
        <Button type="button" variant="outline" onClick={alTerminar}>
          Cancelar
        </Button>
        <Button type="submit" disabled={guardado.isPending || (!vlan && !elegido)}>
          {vlan ? 'Guardar' : 'Registrar'}
        </Button>
      </div>
    </form>
  )
}
