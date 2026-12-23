import { useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { CampoSeleccion } from '@/componentes/comunes/CampoSeleccion'
import { Button } from '@/componentes/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/componentes/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/componentes/ui/dialog'
import { DialogoModeloRapido } from '@/funcionalidades/catalogo/componentes/DialogoModeloRapido'
import { useMarcas, useModelos, useTipo, useTipos } from '@/funcionalidades/catalogo/hooks'
import { useTienePermiso } from '@/funcionalidades/seguridad/hooks/usePermisos'
import { leerErrores, mensajeError } from '@/funcionalidades/seguridad/errores'
import { CamposPropios } from './CamposPropios'
import { SelectorCustodio } from './SelectorCustodio'
import { useFicha } from '../ficha'
import { useRegistrarDispositivo } from '../hooks'
import { marcaYModelo } from '../textos'
import type { DatosAlta } from '../tipos'

const TODAS = '0'

const VACIO: DatosAlta = {
  modelo_dispositivo_id: null,
  ambiente_id: null,
  estado: 'en_almacen',
  custodio_id: null,
  nombre: '',
  codigo_patrimonial: null,
  numero_serie: null,
  direccion_mac: null,
  nombre_stack: null,
  fecha_adquisicion: null,
  proveedor: null,
  garantia_hasta: null,
  atributos: {},
  capacidad_rack_u: null,
  rack_id: null,
  posicion_rack_u: null,
  unidades_rack: null,
}

const SIN_MONTAR = { rack_id: null, posicion_rack_u: null, unidades_rack: null }

interface Props {
  abierto: boolean
  alCerrar: () => void
}

/** Registro de un dispositivo en una ventana sobre el inventario (CU-05). */
export function DialogoRegistro({ abierto, alCerrar }: Props) {
  return (
    // Un clic fuera no la cierra: se perdería lo escrito.
    <Dialog open={abierto} onOpenChange={(a) => !a && alCerrar()} disablePointerDismissal>
      <DialogContent className="max-h-[90vh] grid-rows-[auto_minmax(0,1fr)_auto] sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>Registrar dispositivo</DialogTitle>
          <DialogDescription>El código interno y los puertos del modelo se crean al guardar; queda por ubicar.</DialogDescription>
        </DialogHeader>
        {/* Se monta al abrir: cada registro empieza vacío. */}
        <FormularioRegistro alCerrar={alCerrar} />
      </DialogContent>
    </Dialog>
  )
}

function FormularioRegistro({ alCerrar }: Pick<Props, 'alCerrar'>) {
  const { abrir } = useFicha()
  const [f, setF] = useState(VACIO)
  const [tipoId, setTipoId] = useState<number | null>(null)
  const [marcaId, setMarcaId] = useState<number | null>(null)
  const [creandoModelo, setCreandoModelo] = useState(false)
  const tienePermiso = useTienePermiso()
  const puedeCrearModelo = tienePermiso('modelos.crear') || tienePermiso('catalogo.gestionar')
  const tipos = useTipos(null)
  const marcas = useMarcas()
  const tipo = useTipo(tipoId ?? 0)
  const modelos = useModelos({ buscar: '', marca_id: marcaId, tipo_id: tipoId, page: 1, por_pagina: 100 })
  const registro = useRegistrarDispositivo()
  const errores = registro.error ? leerErrores(registro.error) : null
  const cambiar = (cambio: Partial<DatosAlta>) => setF((d) => ({ ...d, ...cambio }))

  function guardar(evento: FormEvent) {
    evento.preventDefault()
    const { es_pasivo, es_rack, icono } = tipo.data ?? {}
    registro.mutate(
      {
        ...f,
        // Por ubicar: ambiente, nombre, estado y montaje se asignan al soltarlo en el diagramador.
        ambiente_id: null,
        nombre: null,
        estado: null,
        ...SIN_MONTAR,
        // Los campos que el tipo elegido no muestra no se envían.
        direccion_mac: es_pasivo || es_rack ? null : f.direccion_mac,
        nombre_stack: icono === 'switch' ? f.nombre_stack : null,
        // Un rack tiene capacidad y no se monta; los demás, al revés.
        ...(es_rack ? {} : { capacidad_rack_u: null }),
      },
      {
        onSuccess: (d) => {
          toast.success(`${d.codigo_interno} registrado: arrástrelo desde «Por ubicar» a un ambiente en Topología física.`, {
            action: { label: 'Ver ficha', onClick: () => abrir(d.id) },
          })
          alCerrar()
        },
        onError: (e) => toast.error(mensajeError(e)),
      },
    )
  }

  return (
    <>
      <form id="form-registro" onSubmit={guardar} className="-mx-4 grid auto-rows-max content-start gap-4 overflow-y-auto px-4 py-1" noValidate>
        <Card>
          <CardHeader>
            <CardTitle>Tipo y modelo</CardTitle>
          </CardHeader>
          <CardContent className="grid items-start gap-3 sm:grid-cols-3">
            <CampoSeleccion
              id="tipo-registro"
              etiqueta="Tipo"
              items={(tipos.data ?? []).map((t) => ({ value: String(t.id), label: t.nombre }))}
              valor={tipoId ? String(tipoId) : null}
              alCambiar={(v) => {
                setTipoId(Number(v))
                cambiar({ modelo_dispositivo_id: null, atributos: {}, ...SIN_MONTAR })
              }}
            />
            <CampoSeleccion
              id="marca-registro"
              etiqueta="Marca"
              items={[{ value: TODAS, label: 'Todas' }, ...(marcas.data ?? []).map((m) => ({ value: String(m.id), label: m.nombre }))]}
              valor={String(marcaId ?? TODAS)}
              alCambiar={(v) => {
                setMarcaId(v === TODAS ? null : Number(v))
                cambiar({ modelo_dispositivo_id: null })
              }}
            />
            <CampoSeleccion
              id="modelo-registro"
              etiqueta="Modelo"
              items={tipoId ? (modelos.data?.data ?? []).map((m) => ({ value: String(m.id), label: `${marcaYModelo(m.marca.nombre, m.nombre)}` })) : []}
              valor={f.modelo_dispositivo_id ? String(f.modelo_dispositivo_id) : null}
              alCambiar={(v) => cambiar({ modelo_dispositivo_id: Number(v) })}
              deshabilitado={!tipoId || modelos.isPlaceholderData}
              marcador={tipoId && modelos.data?.data.length === 0 ? 'No hay modelos' : undefined}
              error={errores?.campos.modelo_dispositivo_id}
            />
            {puedeCrearModelo && (
              <div className="sm:col-span-3">
                <Button type="button" variant="outline" size="sm" disabled={!tipo.data} onClick={() => setCreandoModelo(true)}>
                  ¿No está el modelo? Registrarlo
                </Button>
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Custodio</CardTitle>
            <CardDescription>
              Ubicación, nombre y estado se asignan al arrastrar el equipo a un aula, oficina o ambiente en Topología física
              (panel Dispositivos → Por ubicar): el nombre lo genera la nomenclatura y queda «En uso».
            </CardDescription>
          </CardHeader>
          <CardContent className="grid items-start gap-3 sm:grid-cols-3">
            <SelectorCustodio
              custodioId={f.custodio_id}
              alCambiar={(custodio_id) => cambiar({ custodio_id })}
              error={errores?.campos.custodio_id}
            />
          </CardContent>
        </Card>

        <CamposPropios f={f} alCambiar={cambiar} tipo={tipo.data} atributos={tipo.data?.atributos ?? []} errores={errores?.campos ?? {}} />

        {errores?.general && <p className="text-sm text-destructive">{errores.general}</p>}
      </form>
      <DialogFooter>
        <Button type="button" variant="outline" onClick={alCerrar}>
          Cancelar
        </Button>
        <Button type="submit" form="form-registro" disabled={registro.isPending}>
          Registrar
        </Button>
      </DialogFooter>
      {/* Fuera del formulario: el envío del diálogo se propagaría al registro a través del portal. */}
      <DialogoModeloRapido
        tipo={tipo.data}
        abierto={creandoModelo}
        alCerrar={() => setCreandoModelo(false)}
        alCrear={(m) => {
          setMarcaId(m.marca.id)
          cambiar({ modelo_dispositivo_id: m.id })
        }}
      />
    </>
  )
}
