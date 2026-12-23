import { useState, type FormEvent } from 'react'
import { Pencil, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { errores } from '../errores'
import { useCambiarIp } from '../hooks'

interface Props {
  dispositivoId: number
  puerto: { id: number; nombre: string }
  /** La anotada, si ya hay una. */
  actual: string | null
  puede: boolean
}

/** MAC del puerto conectado: se agrega o se corrige aquí mismo, sin ir a Puertos. */
export function AgregarMac({ dispositivoId, puerto, actual, puede }: Props) {
  const cambiar = useCambiarIp()
  const [abierto, setAbierto] = useState(false)
  const [mac, setMac] = useState('')
  const [error, setError] = useState<string | null>(null)
  const id = `mac-${puerto.id}`

  function abrir() {
    setMac(actual ?? '')
    setError(null)
    setAbierto(true)
  }

  function guardar(ev: FormEvent) {
    ev.preventDefault()
    cambiar.mutate(
      { accion: 'mac', dispositivoId, datos: { interfaz_id: puerto.id, direccion_mac: mac.trim() } },
      {
        onSuccess: () => {
          setAbierto(false)
          toast.success(`MAC del puerto ${puerto.nombre} guardada.`)
        },
        onError: (err) => {
          const e = errores(err)
          setError(e.direccion_mac ?? e.general ?? 'No se pudo guardar.')
        },
      },
    )
  }

  if (!abierto) {
    return (
      <p className="flex items-center justify-between gap-2 text-sm">
        <span className="text-muted-foreground">MAC ({puerto.nombre})</span>
        {actual ? (
          <span className="flex items-center gap-1 font-mono">
            {actual}
            {puede && (
              <Button size="icon-sm" variant="ghost" aria-label={`Corregir la MAC del puerto ${puerto.nombre}`} title="Corregir MAC" onClick={abrir}>
                <Pencil />
              </Button>
            )}
          </span>
        ) : puede ? (
          <Button size="sm" variant="outline" onClick={abrir}>
            <Plus /> Agregar MAC
          </Button>
        ) : (
          <span className="text-muted-foreground">Sin anotar</span>
        )}
      </p>
    )
  }
  return (
    <form className="grid gap-1 rounded-md border p-2" onSubmit={guardar}>
      <Label htmlFor={id}>MAC del puerto {puerto.nombre}</Label>
      <Input id={id} className="h-8 font-mono" placeholder="AA:BB:CC:DD:EE:FF" value={mac} onChange={(ev) => setMac(ev.target.value)} aria-invalid={!!error} autoFocus />
      {error && <p className="text-xs text-destructive">{error}</p>}
      <div className="mt-1 flex gap-2">
        <Button size="sm" type="submit" disabled={cambiar.isPending || !mac.trim()}>
          Guardar
        </Button>
        <Button size="sm" type="button" variant="ghost" onClick={() => setAbierto(false)}>
          Cancelar
        </Button>
      </div>
    </form>
  )
}
