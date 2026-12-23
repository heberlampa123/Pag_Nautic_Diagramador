/** Espacio que se agrega a la izquierda de la imagen para lo que solo se ve al exportar (`data-solo-exportar`). */
const ANCHO_NOMBRES = 90

export function exportarPng(svg: SVGSVGElement, nombre: string, fondo: string): Promise<void> {
  const copia = svg.cloneNode(true) as SVGSVGElement
  const { x, y, width, height } = svg.viewBox.baseVal
  const extras = copia.querySelectorAll('[data-solo-exportar]')
  extras.forEach((n) => n.removeAttribute('display'))
  const margen = extras.length ? ANCHO_NOMBRES : 0
  const caja = { width: width + margen, height }
  copia.setAttribute('viewBox', `${x - margen} ${y} ${caja.width} ${height}`)
  copia.setAttribute('xmlns', 'http://www.w3.org/2000/svg')
  copia.setAttribute('width', String(caja.width))
  copia.setAttribute('height', String(caja.height))
  const xml = new XMLSerializer().serializeToString(copia)
  return new Promise((resolver, rechazar) => {
    const imagen = new Image()
    imagen.onload = () => {
      const escala = 2
      const lienzo = document.createElement('canvas')
      lienzo.width = caja.width * escala
      lienzo.height = caja.height * escala
      const ctx = lienzo.getContext('2d')!
      ctx.fillStyle = fondo
      ctx.fillRect(0, 0, lienzo.width, lienzo.height)
      ctx.scale(escala, escala)
      ctx.drawImage(imagen, 0, 0, caja.width, caja.height)
      lienzo.toBlob((b) => {
        if (!b) return rechazar(new Error('sin imagen'))
        const a = document.createElement('a')
        a.href = URL.createObjectURL(b)
        a.download = nombre
        a.click()
        setTimeout(() => URL.revokeObjectURL(a.href), 4000)
        resolver()
      }, 'image/png')
    }
    imagen.onerror = () => rechazar(new Error('sin imagen'))
    imagen.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(xml)
  })
}
