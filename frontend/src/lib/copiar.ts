/** Copia un texto. Sin HTTPS el navegador no ofrece el portapapeles: se copia desde un campo oculto, puesto junto a `cerca`. */
export async function copiar(texto: string, cerca: HTMLElement): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(texto)
    return true
  } catch {
    const campo = document.createElement('textarea')
    campo.value = texto
    campo.readOnly = true
    campo.style.cssText = 'position:fixed;opacity:0'
    // Dentro de la misma ventana: fuera de ella no puede recibir el foco.
    cerca.after(campo)
    campo.select()
    const copiado = document.execCommand('copy')
    campo.remove()
    cerca.focus()
    return copiado
  }
}
