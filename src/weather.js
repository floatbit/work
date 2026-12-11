export function weatherCondition(code, isDay = true) {
  if (code === null || code === undefined) return { label: 'Unavailable', icon: 'cloud', tone: 'cloudy' }
  if (code === 0) return { label: isDay ? 'Sunny' : 'Clear', icon: isDay ? 'sun' : 'moon', tone: 'clear' }
  if (code === 1) return { label: isDay ? 'Mostly sunny' : 'Mostly clear', icon: isDay ? 'sun' : 'moon', tone: 'clear' }
  if (code === 2) return { label: 'Partly cloudy', icon: isDay ? 'cloudSun' : 'cloudMoon', tone: 'cloudy' }
  if (code === 3) return { label: 'Cloudy', icon: 'cloud', tone: 'cloudy' }
  if ([45,48].includes(code)) return { label: 'Fog', icon: 'fog', tone: 'cloudy' }
  if ([51,53,55,56,57].includes(code)) return { label: 'Drizzle', icon: 'rain', tone: 'rainy' }
  if ([61,63,65,66,67,80,81,82].includes(code)) return { label: 'Rain', icon: 'rain', tone: 'rainy' }
  if ([71,73,75,77,85,86].includes(code)) return { label: 'Snow', icon: 'snow', tone: 'snowy' }
  if ([95,96,99].includes(code)) return { label: 'Storms', icon: 'storm', tone: 'rainy' }
  return { label: 'Unavailable', icon: 'cloud', tone: 'cloudy' }
}
