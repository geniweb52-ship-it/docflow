/** « teck, livraison ,, magasin » → ["teck", "livraison", "magasin"] (le serveur retire aussi les doublons). */
export function splitKeywords(raw?: string): string[] {
  return (raw ?? '')
    .split(/[,;]/)
    .map((k) => k.trim())
    .filter(Boolean)
    .slice(0, 20)
}
