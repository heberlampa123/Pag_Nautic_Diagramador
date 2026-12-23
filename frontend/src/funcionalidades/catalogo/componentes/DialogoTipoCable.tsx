import { useState } from 'react'
import { Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Button } from '@/componentes/ui/button'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useDetalle } from '@/hooks/useDetalle'
import { useGuardarTipoCable } from '../hooks'
import { MEDIOS_CABLE, type DatosTipoCable, type MedioCable, type TipoCable } from '../tipos'

interface Props {
  abierto: boolean
  /** Sin él, se registra uno nuevo. */
  tipo?: TipoCable
  alCerrar: () => void
}

const MEDIOS = Object.entries(MEDIOS_CABLE).map(([value, label]) => ({
  value,
  label,
}))

/** Tipo de cable con su medio y sus categorías (RF-55). */
export function DialogoTipoCable({ abierto, ...props }: Props) {
  return (
    <DialogoFormulario abierto={abierto} alCerrar={props.alCerrar}>
      <Campos {...props} />
    </DialogoFormulario>
  )
}

function Campos({ tipo, alCerrar }: Omit<Props, 'abierto'>) {
  const { abrir } = useDetalle()
  const [datos, setDatos] = useState<DatosTipoCable>({
    nombre: tipo?.nombre ?? '',
    medio: tipo?.medio ?? 'cobre',
    categorias: (tipo?.categorias ?? []).map(({ id, nombre }) => ({ id, nombre })),
  })
  const guardar = useGuardarTipoCable()
  const errores = guardar.error ? leerErrores(guardar.error) : null
  // El servidor devuelve categorias.N.nombre por fila; se muestra el primero.
  const errorCategorias =
    errores && (errores.campos.categorias ?? Object.entries(errores.campos).find(([c]) => c.startsWith('categorias.'))?.[1])
  const usadas = new Set(tipo?.categorias.filter((c) => (c.conexiones_count ?? 0) > 0).map((c) => c.id))

  const cambiarCategoria = (i: number, nombre: string) =>
    setDatos((d) => ({
      ...d,
      categorias: d.categorias.map((c, j) => (j === i ? { ...c, nombre } : c)),
    }))

  function enviar() {
    guardar.mutate(
      {
        id: tipo?.id,
        ...datos,
        categorias: datos.categorias.filter((c) => c.id || c.nombre.trim()),
      },
      {
        onSuccess: (t) => {
          if (tipo) toast.success(`«${t.nombre}» guardado.`)
          else toast.success(`«${t.nombre}» registrado.`, { action: { label: 'Ver detalles', onClick: () => abrir('cable', t.id) } })
          alCerrar()
        },
      },
    )
  }

  return (
    <Formulario
      id="form-tipo-cable"
      titulo={tipo ? 'Editar tipo de cable' : 'Registrar tipo de cable'}
      descripcion="El medio decide qué puertos puede unir: cobre con cobre, fibra con fibra."
      enviar={tipo ? 'Guardar' : 'Registrar'}
      deshabilitado={guardar.isPending}
      error={errores?.general}
      alEnviar={enviar}
      alCerrar={alCerrar}
    >
      <CampoFormulario
        id="nombre"
        etiqueta="Nombre"
        autoFocus
        placeholder="Ej. Fibra OM4"
        value={datos.nombre}
        error={errores?.campos.nombre}
        onChange={(e) => setDatos((d) => ({ ...d, nombre: e.target.value }))}
      />
      <CampoSeleccion
        id="medio"
        etiqueta="Medio"
        items={MEDIOS}
        valor={datos.medio}
        deshabilitado={(tipo?.conexiones_count ?? 0) > 0}
        error={errores?.campos.medio}
        alCambiar={(v) => setDatos((d) => ({ ...d, medio: v as MedioCable }))}
      />
      <div className="grid gap-2">
        <Label>Categorías</Label>
        {datos.categorias.length === 0 && <p className="text-sm text-muted-foreground">Sin categorías.</p>}
        {datos.categorias.map((c, i) => (
          <div key={c.id ?? `n${i}`} className="flex gap-2">
            <Input
              aria-label={`Categoría ${i + 1}`}
              placeholder="Ej. Cat6"
              value={c.nombre}
              onChange={(e) => cambiarCategoria(i, e.target.value)}
            />
            <Button
              type="button"
              variant="ghost"
              size="icon"
              aria-label={`Quitar la categoría ${c.nombre}`}
              title={c.id && usadas.has(c.id) ? 'La usan conexiones: no puede quitarse.' : undefined}
              disabled={!!c.id && usadas.has(c.id)}
              onClick={() =>
                setDatos((d) => ({
                  ...d,
                  categorias: d.categorias.filter((_, j) => j !== i),
                }))
              }
            >
              <Trash2 />
            </Button>
          </div>
        ))}
        <div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() =>
              setDatos((d) => ({
                ...d,
                categorias: [...d.categorias, { nombre: '' }],
              }))
            }
          >
            <Plus /> Agregar categoría
          </Button>
        </div>
        {errorCategorias && <p className="text-sm text-destructive">{errorCategorias}</p>}
      </div>
    </Formulario>
  )
}
