/** «Ubiquiti UniFi U6 Pro», sin repetir la marca si el modelo ya empieza con ella. */
export function marcaYModelo(marca: string, modelo: string) {
  const repetida = `${modelo} `.toLowerCase().startsWith(`${marca} `.toLowerCase())
  return repetida ? modelo : `${marca} ${modelo}`
}

/** «Sede / Edificio / Piso / Ambiente» en dos líneas: lo cercano («Piso · Ambiente») y lo general («Edificio · Sede»). */
export function lineasUbicacion(nombre: string): [string, string] {
  const [sede, edificio, ...resto] = nombre.split(' / ')
  return [resto.join(' · '), [edificio, sede].filter(Boolean).join(' · ')]
}

/** «Edificio / Piso / Ambiente» en dos líneas: «Piso · Ambiente» y «Edificio». */
export function lineasLugar(lugar: string): [string, string] {
  const [edificio, ...resto] = lugar.split(' / ')
  return [resto.join(' · '), edificio]
}
