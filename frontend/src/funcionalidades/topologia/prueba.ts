import { useCallback, useEffect, useState } from 'react'
import { toast } from 'sonner'
import { mensajeError } from '@/funcionalidades/seguridad/errores'
import { usePing } from './hooks'
import type { ExtremoPrueba } from './tipos'

/** Columna derecha de las topologías: durante la prueba muestra su panel, para no tapar el diagrama. */
export const COLUMNA_TOPOLOGIA = 'columna-topologia'

interface EquipoDiagrama {
  id: number
  nombre: string
  tipo: { icono: string; nombre: string }
  visible: boolean
}

interface Elegidos {
  origen: ExtremoPrueba | null
  destino: ExtremoPrueba | null
  /** Rack en el que falta elegir cuál de sus equipos. */
  rack: { nombre: string; equipos: (ExtremoPrueba & { detalle: string })[] } | null
}

const NADA: Elegidos = { origen: null, destino: null, rack: null }

/**
 * Prueba de conexión de un diagrama. Con los dos extremos elegidos se prueba sola, y se vuelve a probar al cambiar
 * un cable o una IP: después de arreglar el problema, el resultado se actualiza sin repetir nada.
 */
export function usePrueba(activa: boolean) {
  const [elegidos, setElegidos] = useState<Elegidos>(NADA)
  const [vez, setVez] = useState(0)
  const { origen, destino } = elegidos
  const { data, error } = usePing(origen?.id ?? null, destino && { id: destino.id })
  const limpiar = useCallback(() => setElegidos(NADA), [])
  // Al salir de la herramienta se olvida la prueba.
  useEffect(() => {
    if (!activa) limpiar()
  }, [activa, limpiar])

  /** El primero es el origen; los siguientes, el destino (con la prueba hecha, clic en otro equipo cambia el destino). */
  function elegir(e: ExtremoPrueba) {
    if (origen && origen.id === e.id) {
      toast.info('Ese es el equipo de origen: elija otro.')
      return
    }
    setElegidos({ ...elegidos, rack: null, [origen ? 'destino' : 'origen']: e })
  }

  return {
    ...elegidos,
    resultado: origen && destino && !error ? (data ?? null) : null,
    error: error ? mensajeError(error) : null,
    vez,
    elegir,
    elegirEquipo(n: EquipoDiagrama) {
      if (!n.visible) toast.error('Ese equipo es de otra área: no puede probarlo.')
      else elegir({ id: n.id, nombre: n.nombre, icono: n.tipo.icono })
    },
    elegirRack(nombre: string, equipos: EquipoDiagrama[]) {
      const suyos = equipos.filter((n) => n.visible).map((n) => ({ id: n.id, nombre: n.nombre, icono: n.tipo.icono, detalle: n.tipo.nombre }))
      if (!suyos.length) toast.info(`${nombre} no tiene equipos de red montados.`)
      else setElegidos({ ...elegidos, rack: { nombre, equipos: suyos } })
    },
    /** Empieza desde un equipo ya elegido en el diagrama. */
    empezar: (n: EquipoDiagrama) => setElegidos({ ...NADA, origen: { id: n.id, nombre: n.nombre, icono: n.tipo.icono } }),
    quitar: (cual: 'origen' | 'destino') => setElegidos({ ...elegidos, rack: null, [cual]: null }),
    invertir: () => setElegidos({ origen: destino, destino: origen, rack: null }),
    repetir: () => setVez((v) => v + 1),
    limpiar,
  }
}

export type Prueba = ReturnType<typeof usePrueba>
