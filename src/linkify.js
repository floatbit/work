// Return text nodes and safe HTTP(S) links; render with Vue interpolation, never HTML.
export function linkify(text = '') {
  const parts = []
  const pattern = /(?:https?:\/\/|www\.)[^\s<>"']+/gi
  let previous = 0
  for (const match of text.matchAll(pattern)) {
    let value = match[0].replace(/[.,!?;:]+$/, '')
    // Keep balanced URL parentheses, but leave surrounding prose punctuation as text.
    for (const [open, close] of [['(', ')'], ['[', ']'], ['{', '}']]) {
      while (value.endsWith(close) && value.split(close).length > value.split(open).length) value = value.slice(0, -1)
    }
    const href = /^www\./i.test(value) ? 'https://' + value : value
    try {
      const url = new URL(href)
      if (!['http:', 'https:'].includes(url.protocol) || !url.hostname) continue
    } catch { continue }
    if (match.index > previous) parts.push({ text: text.slice(previous, match.index) })
    parts.push({ text: value, href })
    previous = match.index + value.length
  }
  if (previous < text.length) parts.push({ text: text.slice(previous) })
  return parts
}
