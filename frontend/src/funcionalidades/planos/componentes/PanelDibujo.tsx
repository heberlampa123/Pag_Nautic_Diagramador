import { useAtajos } from '@/hooks/useAtajos'
import type { ComponentType } from 'react'
import { Eraser, Minus, MousePointer2, Plus, Trash2 } from 'lucide-react'
import { Pista, Seccion } from '@/componentes/comunes/PanelLateral'
import { Button } from '@/componentes/ui/button'
import { Checkbox } from '@/componentes/ui/checkbox'
import { Label } from '@/componentes/ui/label'
import { BarraFlotante, BotonBarra } from '@/funcionalidades/topologia/componentes/BarraFlotante'
import { cn } from '@/lib/utils'
import { encajar, nombrePieza, type Abertura, type Muro } from '../dibujo'
import { TECLAS, type EditorDibujo, type Herramienta } from '../editorDibujo'
import { PosicionesPieza } from './PosicionesPieza'

/** El ícono es el mismo símbolo que queda en el plano. */
const simbolo = (trazo: string, grosor = 1.8) =>
  function Simbolo({ className }: { className?: string }) {
    return (
      <svg viewBox="0 0 24 24" className={className} fill="none" stroke="currentColor" strokeWidth={grosor} aria-hidden>
        <path d={trazo} />
      </svg>
    )
  }

interface Opcion {
  id: Herramienta
  nombre: string
  icono: ComponentType<{ className?: string }>
}

/** Cómo se comporta el cursor, igual que en las topologías. */
const MODOS: Opcion[] = [
  { id: 'elegir', nombre: 'Elegir y mover', icono: MousePointer2 },
  { id: 'borrar', nombre: 'Borrar: clic en una pieza', icono: Eraser },
]

/** Lo que se agrega al plano: se toma del panel izquierdo, como un cable. */
const PIEZAS: Opcion[] = [
  { id: 'exterior', nombre: 'Muro exterior', icono: simbolo('M4 20V5h16', 6) },
  { id: 'interior', nombre: 'Muro interior', icono: simbolo('M4 20V5h16', 2.5) },
  { id: 'puerta', nombre: 'Puerta', icono: simbolo('M1 20h4M5 20V6M5 6a14 14 0 0 1 14 14M19 20h4') },
  { id: 'ventana', nombre: 'Ventana', icono: simbolo('M1 12h22M4 8h16v8H4z') },
  { id: 'escalera', nombre: 'Escalera', icono: simbolo('M4 2h16v20H4zM12 8v14M4 8h16M4 13h16M4 18h16') },
]

const AYUDA: Record<Herramienta, string> = {
  elegir: 'Clic en un muro, puerta, ventana o escalera para ver aquí sus opciones; arrástrelo para moverlo.',
  exterior: 'Clic en cada esquina. Termina al volver a la primera, con doble clic o con Esc. Con Shift sale inclinado.',
  interior: 'Clic en cada esquina. Termina con doble clic o con Esc. Con Shift sale inclinado.',
  puerta: 'Acerque el puntero a un muro y haga clic para poner la puerta.',
  ventana: 'Acerque el puntero a un muro y haga clic para poner la ventana.',
  escalera: 'Arrastre un recuadro del tamaño de la escalera, o haga clic para poner una común.',
  borrar: 'Clic en lo que quiera quitar: se marca en rojo. Un muro se quita con sus puertas y ventanas.',
}

/** Modos del cursor, en el mismo lugar que en las topologías. Con una pieza en mano sigue el puntero, como con un cable. */
export function BarraDibujo({ editor }: { editor: EditorDibujo }) {
  const borrando = editor.herramienta === 'borrar'
  useAtajos('Editar plano', [
    ...[...MODOS, ...PIEZAS].map((m) => ({ teclas: TECLAS[m.id], texto: m.nombre })),
    { teclas: 'Supr', texto: 'Eliminar la pieza elegida' },
    { teclas: 'Esc', texto: 'Terminar el muro o volver a elegir' },
  ])
  return (
    <BarraFlotante nombre="Modos del plano">
      {MODOS.map((m) => (
        <BotonBarra
          key={m.id}
          icono={m.icono}
          nombre={m.nombre}
          tecla={TECLAS[m.id]}
          activo={borrando === (m.id === 'borrar')}
          peligro={m.id === 'borrar'}
          onClick={() => editor.usar(m.id)}
        />
      ))}
    </BarraFlotante>
  )
}

/** Panel de la izquierda mientras se corrige el plano: las piezas para agregar, que se toman como los cables de la topología. */
export function PiezasDibujo({ editor }: { editor: EditorDibujo }) {
  const enMano = PIEZAS.find((p) => p.id === editor.herramienta)
  return (
    <Seccion titulo="Estructura">
      <div className="grid gap-0.5">
        {PIEZAS.map(({ id, nombre, icono: Icono }) => {
          const activa = enMano?.id === id
          return (
            <button
              key={id}
              type="button"
              aria-pressed={activa}
              title={activa ? 'Soltar' : `Agregar: ${nombre.toLowerCase()}`}
              onClick={() => editor.usar(activa ? 'elegir' : id)}
              className={cn(
                'flex items-center gap-2.5 rounded-md px-1.5 py-1.5 text-left text-xs transition-colors hover:bg-muted/60',
                activa && 'bg-primary/10 shadow-[inset_3px_0_0_var(--primary)]',
              )}
            >
              <Icono className="size-5 shrink-0" />
              <span className="min-w-0 flex-1 truncate font-medium">{nombre}</span>
              <span className="font-mono text-[10px] text-muted-foreground">{activa ? 'EN MANO' : TECLAS[id]}</span>
            </button>
          )
        })}
      </div>
      <Pista>
        {enMano ? `${AYUDA[enMano.id]} Esc la suelta. Clic derecho y arrastrar: mover la vista.` : 'Tome una pieza para agregarla al plano.'}
      </Pista>
    </Seccion>
  )
}

/** Panel de la derecha mientras se corrige el plano: las opciones de la pieza elegida. */
export function PanelDibujo({ editor, tieneFondo }: { editor: EditorDibujo; tieneFondo: boolean }) {
  const { dibujo, herramienta, elegido, cambiar } = editor
  const nombre = nombrePieza(dibujo, elegido)
  const muro = dibujo.muros.find((m) => m.id === elegido)
  const abertura = dibujo.aberturas.find((a) => a.id === elegido)

  return (
    <>
      {nombre && elegido !== null ? (
        <Seccion titulo={nombre}>
          <div className="grid gap-3 rounded-md border p-3 text-sm">
            <PosicionesPieza key={elegido} id={elegido} dibujo={dibujo} alProbar={editor.setPrueba} alElegir={(d) => cambiar(() => d)} />
            {muro && <OpcionesMuro muro={muro} editor={editor} />}
            {abertura && <OpcionesAbertura abertura={abertura} editor={editor} />}
            <Button variant="destructive" size="sm" onClick={() => editor.eliminar(elegido)}>
              <Trash2 /> Eliminar {nombre.toLowerCase()}
            </Button>
          </div>
        </Seccion>
      ) : (
        <Pista>{herramienta === 'borrar' ? AYUDA.borrar : AYUDA.elegir}</Pista>
      )}
      {tieneFondo && (
        <Label className="flex items-center gap-2 font-normal">
          <Checkbox checked={dibujo.mostrar_fondo} onCheckedChange={(v) => cambiar((d) => ({ ...d, mostrar_fondo: !!v }))} />
          Seguir mostrando la imagen al terminar
        </Label>
      )}
    </>
  )
}

function OpcionesMuro({ muro, editor }: { muro: Muro; editor: EditorDibujo }) {
  const poner = (exterior: boolean) => editor.cambiar((d) => ({ ...d, muros: d.muros.map((m) => (m.id === muro.id ? { ...m, exterior } : m)) }))
  return (
    <div className="grid grid-cols-2 gap-1">
      {[true, false].map((exterior) => (
        <Button
          key={String(exterior)}
          size="sm"
          variant={muro.exterior === exterior ? 'default' : 'outline'}
          aria-pressed={muro.exterior === exterior}
          onClick={() => muro.exterior !== exterior && poner(exterior)}
        >
          {exterior ? 'Exterior' : 'Interior'}
        </Button>
      ))}
    </div>
  )
}

function OpcionesAbertura({ abertura: a, editor }: { abertura: Abertura; editor: EditorDibujo }) {
  const muro = editor.dibujo.muros.find((m) => m.id === a.muro)
  /** Con otro ancho puede no caber: entonces el botón se desactiva. */
  const conAncho = (ancho: number) => {
    const nueva = muro && encajar(editor.dibujo, muro, { ...a, ancho })
    return nueva && nueva.ancho === ancho ? nueva : null
  }
  const poner = (nueva: Abertura) => editor.cambiar((d) => ({ ...d, aberturas: d.aberturas.map((o) => (o.id === a.id ? nueva : o)) }))
  const menos = conAncho(a.ancho - 5)
  const mas = conAncho(a.ancho + 5)
  return (
    <div className="flex items-center justify-between">
      <span>Ancho</span>
      <span className="flex items-center gap-2">
        <Button size="icon-sm" variant="outline" aria-label="Más angosta" disabled={!menos} onClick={() => menos && poner(menos)}>
          <Minus />
        </Button>
        <span className="w-7 text-center tabular-nums">{a.ancho}</span>
        <Button size="icon-sm" variant="outline" aria-label="Más ancha" disabled={!mas} onClick={() => mas && poner(mas)}>
          <Plus />
        </Button>
      </span>
    </div>
  )
}
