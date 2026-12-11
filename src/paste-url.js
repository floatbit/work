export function pastedUrl(text) {
  const value = text.trim()
  if (!value || /\s/.test(value) || !/^(https?:\/\/|www\.)/i.test(value)) return null
  try {
    const url = new URL(/^www\./i.test(value) ? 'https://' + value : value)
    return ['http:', 'https:'].includes(url.protocol) && url.hostname ? url.href : null
  } catch { return null }
}
