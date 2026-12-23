import { useState, type KeyboardEvent } from 'react'
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/componentes/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/componentes/ui/table'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { MEDIOS_PUERTO, type Medio } from '../tipos'

export interface PuertoEnEdicion {
  /** Identifica la fila mientras se edita. */
  fila: string
  nombre: string
  medio: Medio
}

const MEDIOS = Object.entries(MEDIOS_PUERTO).map(([value, label]) => ({ value, label }))

/** Límite de puertos por modelo; el mismo del servidor. */
const MAXIMO = 400

interface Props {
  puertos: PuertoEnEdicion[]
  alCambiar: (puertos: PuertoEnEdicion[]) => void
  /** Los puertos del tipo elegido tienen cara frontal y posterior. */
  tieneCaras: boolean
  /** Errores del servidor por campo, ej. "puertos.0.nombre". */
  errores?: Record<string, string>
}

/** Puertos de un modelo en su orden físico. Se agregan por grupos: prefijo + número correlativo. */
export function EditorPuertos({ puertos, alCambiar, tieneCaras, errores = {} }: Props) {
  const [grupo, setGrupo] = useState({ prefijo: '', desde: '1', cantidad: '24', medio: 'cobre' as Medio })
  const desde = Number(grupo.desde)
  const cantidad = Number(grupo.cantidad)
  const grupoValido =
    grupo.desde !== '' && Number.isInteger(desde) && desde >= 0 && Number.isInteger(cantidad) && cantidad >= 1 && puertos.length + cantidad <= MAXIMO
  const errorPuertos = errores.puertos ?? (Object.keys(errores).some((c) => c.startsWith('puertos.')) ? 'Revise los puertos marcados.' : null)

  const cambiar = (i: number, cambio: Partial<PuertoEnEdicion>) => alCambiar(puertos.map((p, j) => (j === i ? { ...p, ...cambio } : p)))

  function mover(i: number, destino: number) {
    const copia = [...puertos]
    copia.splice(destino, 0, ...copia.splice(i, 1))
    alCambiar(copia)
  }

  function agregarGrupo() {
    const marca = Date.now()
    const nuevos = Array.from({ length: cantidad }, (_, n) => ({
      fila: `nuevo-${marca}-${puertos.length + n}`,
      nombre: `${grupo.prefijo}${desde + n}`,
      medio: grupo.medio,
    }))
    alCambiar([...puertos, ...nuevos])
  }

  /** Enter en los campos del grupo agrega los puertos en vez de guardar el modelo. */
  function alPulsar(evento: KeyboardEvent) {
    if (evento.key === 'Enter' && evento.target instanceof HTMLInputElement) {
      evento.preventDefault()
      if (grupoValido) agregarGrupo()
    }
  }

  return (
    <div className="grid gap-4">
      <div className="grid items-end gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_6rem_6rem_10rem_auto]" onKeyDown={alPulsar}>
        <CampoFormulario
          id="grupo-prefijo"
          etiqueta="Prefijo"
          placeholder="Gi0/"
          maxLength={40}
          value={grupo.prefijo}
          onChange={(e) => setGrupo({ ...grupo, prefijo: e.target.value })}
        />
        <CampoFormulario
          id="grupo-desde"
          etiqueta="Desde"
          type="number"
          min={0}
          value={grupo.desde}
          onChange={(e) => setGrupo({ ...grupo, desde: e.target.value })}
        />
        <CampoFormulario
          id="grupo-cantidad"
          etiqueta="Cantidad"
          type="number"
          min={1}
          max={MAXIMO}
          value={grupo.cantidad}
          onChange={(e) => setGrupo({ ...grupo, cantidad: e.target.value })}
        />
        <CampoSeleccion
          id="grupo-medio"
          etiqueta="Medio"
          items={MEDIOS}
          valor={grupo.medio}
          alCambiar={(v) => setGrupo({ ...grupo, medio: v as Medio })}
        />
        <Button type="button" variant="outline" disabled={!grupoValido} onClick={agregarGrupo}>
          <Plus /> Agregar
        </Button>
      </div>

      {errorPuertos && <p className="text-sm text-destructive">{errorPuertos}</p>}
      {puertos.length === 0 ? (
        <p className="text-sm text-muted-foreground">Sin puertos.</p>
      ) : (
        <>
          <div className="flex items-center justify-between">
            <p className="text-sm text-muted-foreground">
              {puertos.length} {puertos.length === 1 ? 'puerto' : 'puertos'}
              {tieneCaras && ', con cara frontal y posterior'}
            </p>
            <Button type="button" variant="ghost" size="sm" className="text-destructive" onClick={() => alCambiar([])}>
              Quitar todos
            </Button>
          </div>
          <div className="max-h-112 overflow-y-auto rounded-xl border bg-card shadow-xs">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead className="w-12">N.º</TableHead>
                  <TableHead>Nombre</TableHead>
                  <TableHead className="w-40">Medio</TableHead>
                  <TableHead className="w-32" />
                </TableRow>
              </TableHeader>
              <TableBody>
                {puertos.map((p, i) => {
                  const error = errores[`puertos.${i}.nombre`] ?? errores[`puertos.${i}.medio`]
                  return (
                    <TableRow key={p.fila}>
                      <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                      <TableCell>
                        <Input
                          aria-label={`Nombre del puerto ${i + 1}`}
                          aria-invalid={!!error}
                          maxLength={50}
                          value={p.nombre}
                          onChange={(e) => cambiar(i, { nombre: e.target.value })}
                        />
                        {error && <p className="text-sm text-destructive">{error}</p>}
                      </TableCell>
                      <TableCell>
                        <Select items={MEDIOS} value={p.medio} onValueChange={(v) => cambiar(i, { medio: v as Medio })}>
                          <SelectTrigger className="w-full" aria-label={`Medio del puerto ${i + 1}`}>
                            <SelectValue />
                          </SelectTrigger>
                          <SelectContent>
                            {MEDIOS.map((m) => (
                              <SelectItem key={m.value} value={m.value}>
                                {m.label}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      </TableCell>
                      <TableCell>
                        <div className="flex justify-end">
                          <Button type="button" variant="ghost" size="icon" aria-label="Subir" disabled={i === 0} onClick={() => mover(i, i - 1)}>
                            <ArrowUp />
                          </Button>
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Bajar"
                            disabled={i === puertos.length - 1}
                            onClick={() => mover(i, i + 1)}
                          >
                            <ArrowDown />
                          </Button>
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="text-destructive"
                            aria-label={`Quitar ${p.nombre || 'puerto'}`}
                            onClick={() => alCambiar(puertos.filter((_, j) => j !== i))}
                          >
                            <Trash2 />
                          </Button>
                        </div>
                      </TableCell>
                    </TableRow>
                  )
                })}
              </TableBody>
            </Table>
          </div>
        </>
      )}
    </div>
  )
}
