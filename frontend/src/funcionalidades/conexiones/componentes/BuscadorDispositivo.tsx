import { useEffect, useState } from 'react'
import { Input } from '@/componentes/ui/input'
import { Label } from '@/componentes/ui/label'
import { useDispositivos } from '@/funcionalidades/dispositivos/hooks'

export interface DispositivoElegido {
  id: number
  nombre: string
  ubicacion: string
}

interface Props {
  id: string
  etiqueta: string
  excluir: number | null
  elegido: DispositivoElegido | null
  alElegir: (d: DispositivoElegido | null) => void
}

/** Busca el equipo de destino por nombre, código o serie; incluye equipos de otros ambientes. */
export function BuscadorDispositivo({ id, etiqueta, excluir, elegido, alElegir }: Props) {
  const [texto, setTexto] = useState('')
  const [buscar, setBuscar] = useState('')
  useEffect(() => {
    const t = setTimeout(() => setBuscar(texto.trim()), 300)
    return () => clearTimeout(t)
  }, [texto])
  const { data, isFetching } = useDispositivos({ buscar, tipo_id: null, estado: null, pendientes: false, page: 1, por_pagina: 8 })
  const resultados = buscar.length >= 2 ? (data?.data ?? []).filter((d) => d.id !== excluir && d.estado !== 'dado_de_baja') : []

  if (elegido) {
    return (
      <div className="grid gap-2">
        <Label>{etiqueta}</Label>
        <div className="flex items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
          <span>
            <span className="font-medium">{elegido.nombre}</span> <span className="text-muted-foreground">· {elegido.ubicacion}</span>
          </span>
          <button type="button" className="text-xs text-primary hover:underline" onClick={() => alElegir(null)}>
            Cambiar
          </button>
        </div>
      </div>
    )
  }

  return (
    <div className="grid gap-2">
      <Label htmlFor={id}>{etiqueta}</Label>
      <Input id={id} placeholder="Nombre, código o serie" value={texto} onChange={(e) => setTexto(e.target.value)} autoComplete="off" />
      {buscar.length >= 2 && (
        <ul className="max-h-48 overflow-auto rounded-md border text-sm">
          {resultados.length === 0 && <li className="px-3 py-2 text-muted-foreground">{isFetching ? 'Buscando…' : 'Sin resultados.'}</li>}
          {resultados.map((d) => (
            <li key={d.id}>
              <button
                type="button"
                className="w-full px-3 py-2 text-left hover:bg-muted"
                onClick={() => alElegir({ id: d.id, nombre: d.nombre, ubicacion: (d.ubicacion?.nombre ?? 'Por ubicar') })}
              >
                <span className="font-medium">{d.nombre}</span>{' '}
                <span className="text-muted-foreground">
                  · {d.tipo.nombre} · {(d.ubicacion?.nombre ?? 'Por ubicar')}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
