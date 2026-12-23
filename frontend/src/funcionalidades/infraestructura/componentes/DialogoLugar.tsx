import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Checkbox } from '@/componentes/ui/checkbox'
import { DialogoFormulario, Formulario } from '@/componentes/comunes/DialogoFormulario'
import { Label } from '@/componentes/ui/label'
import { CampoFormulario } from '@/funcionalidades/seguridad/componentes/CampoFormulario'
import { useArbolUnidades } from '@/funcionalidades/organizacion/hooks'
import { leerErrores } from '@/funcionalidades/seguridad/errores'
import { useActualizarLugar, useCrearLugar, useTiposAmbiente } from '../hooks'
import { CampoPiso, PISO_PROPUESTO, usePisoElegido } from './CampoPiso'
import { NIVELES, type DatosLugar, type Lugar, type Nivel, type Padre } from '../tipos'

interface Props {
  nivel: Nivel
  /** Dónde se crea; al editar no se usa. */
  padre: Padre
  /** Lugar que se edita; sin él, se crea uno nuevo. */
  lugar: Lugar | null
  abierto: boolean
  alCambiarAbierto: (abierto: boolean) => void
}

const SIN_UNIDAD = '0'

function inicial(lugar: Lugar | null) {
  return {
    nombre: lugar?.nombre ?? '',
    codigo: lugar?.codigo ?? '',
    direccion: lugar?.direccion ?? '',
    piso: PISO_PROPUESTO,
    tipo: lugar?.tipo ? String(lugar.tipo.id) : null,
    principal: lugar?.es_tecnico_principal ?? false,
    unidad: String(lugar?.unidad?.id ?? SIN_UNIDAD),
  }
}

export function DialogoLugar({ nivel, padre, lugar, abierto, alCambiarAbierto }: Props) {
  const [f, setF] = useState(() => inicial(lugar))
  const crear = useCrearLugar()
  const actualizar = useActualizarLugar()
  const mutacion = lugar ? actualizar : crear
  const tipos = useTiposAmbiente(nivel === 'ambiente' && abierto)
  const unidades = useArbolUnidades('activos', nivel === 'ambiente' && abierto)
  const edificioId = padre?.nivel === 'edificio' ? padre.id : (lugar?.ruta?.find((p) => p.nivel === 'edificio')?.id ?? 0)
  const piso = usePisoElegido(edificioId, f.piso, nivel === 'piso' && abierto, nivel === 'piso' ? lugar : null)
  const errores = mutacion.error ? leerErrores(mutacion.error) : null
  const { singular, genero } = NIVELES[nivel]

  useEffect(() => {
    if (abierto) {
      setF(inicial(lugar))
      crear.reset()
      actualizar.reset()
    }
    // Solo al abrir: reinicia el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [abierto, lugar])

  const tipoElegido = tipos.data?.find((t) => String(t.id) === f.tipo)

  function enviar() {
    const datos: DatosLugar = { nombre: f.nombre }
    if (nivel === 'sede' || nivel === 'edificio' || nivel === 'ambiente') datos.codigo = f.codigo || null
    if (nivel === 'sede') datos.direccion = f.direccion || null
    if (nivel === 'piso' && piso.datos) Object.assign(datos, piso.datos)
    if (nivel === 'ambiente') {
      datos.tipo_ambiente_id = f.tipo ? Number(f.tipo) : undefined
      datos.es_tecnico_principal = !!tipoElegido?.es_tecnico && f.principal
      datos.unidad_organizacional_id = f.unidad === SIN_UNIDAD ? null : Number(f.unidad)
    }

    const alTerminar = {
      onSuccess: (l: Lugar) => {
        toast.success(lugar ? `«${l.nombre}» actualizado.` : `«${l.nombre}» registrad${genero}.`)
        alCambiarAbierto(false)
      },
    }
    if (lugar) actualizar.mutate({ nivel, id: lugar.id, datos }, alTerminar)
    else crear.mutate({ padre, datos }, alTerminar)
  }

  const general = errores?.general ?? errores?.campos.lugar

  return (
    <DialogoFormulario abierto={abierto} alCerrar={() => alCambiarAbierto(false)}>
      <Formulario
        id="form-lugar"
        titulo={`${lugar ? 'Editar' : 'Registrar'} ${singular}`}
        descripcion={nivel === 'piso' && !lugar ? 'Se crea con su ambiente «Áreas comunes».' : undefined}
        enviar={lugar ? 'Guardar' : 'Registrar'}
        deshabilitado={mutacion.isPending || (nivel === 'piso' && !piso.datos)}
        error={general}
        alEnviar={enviar}
        alCerrar={() => alCambiarAbierto(false)}
      >
        {nivel === 'piso' ? (
          <CampoPiso
            id="piso"
            etiqueta="Piso"
            piso={piso}
            alCambiar={(c) => setF((d) => ({ ...d, piso: { ...d.piso, ...c } }))}
            errorNombre={errores?.campos.nombre}
            errorNivel={errores?.campos.nivel}
          />
        ) : (
          <CampoFormulario
            id="nombre"
            etiqueta="Nombre"
            autoFocus
            value={f.nombre}
            error={errores?.campos.nombre}
            onChange={(e) => setF((d) => ({ ...d, nombre: e.target.value }))}
          />
        )}
        {nivel !== 'piso' && (
          <CampoFormulario
            id="codigo"
            etiqueta={nivel === 'ambiente' ? 'Código (opcional)' : 'Código'}
            value={f.codigo}
            error={errores?.campos.codigo}
            onChange={(e) => setF((d) => ({ ...d, codigo: e.target.value }))}
          />
        )}
        {nivel === 'sede' && (
          <CampoFormulario
            id="direccion"
            etiqueta="Dirección (opcional)"
            value={f.direccion}
            error={errores?.campos.direccion}
            onChange={(e) => setF((d) => ({ ...d, direccion: e.target.value }))}
          />
        )}
        {nivel === 'ambiente' && (
          <>
            <CampoSeleccion
              id="tipo"
              etiqueta="Tipo"
              items={(tipos.data ?? []).map((t) => ({ value: String(t.id), label: t.nombre }))}
              valor={f.tipo}
              alCambiar={(tipo) => setF((d) => ({ ...d, tipo }))}
              error={errores?.campos.tipo_ambiente_id}
            />
            {tipoElegido?.es_tecnico && (
              <Label className="flex items-center gap-2 font-normal">
                <Checkbox checked={f.principal} onCheckedChange={(v) => setF((d) => ({ ...d, principal: !!v }))} />
                Ambiente técnico principal del edificio (reemplaza al actual)
              </Label>
            )}
            <CampoSeleccion
              id="unidad"
              etiqueta="Unidad responsable (opcional)"
              items={[
                { value: SIN_UNIDAD, label: '— Sin unidad —' },
                ...(unidades.arbol ?? []).map((u) => ({ value: String(u.id), label: u.ruta })),
              ]}
              valor={f.unidad}
              alCambiar={(unidad) => setF((d) => ({ ...d, unidad }))}
              error={errores?.campos.unidad_organizacional_id}
            />
            {errores?.campos.es_tecnico_principal && (
              <p className="text-sm text-destructive">{errores.campos.es_tecnico_principal}</p>
            )}
          </>
        )}
      </Formulario>
    </DialogoFormulario>
  )
}
