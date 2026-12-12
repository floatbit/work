export function alarmDateLabel(timestamp, now, timezone) {
  const date = new Date(timestamp)
  const day = new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' })
  if (day.format(date) === day.format(new Date(now))) {
    return 'Today, ' + new Intl.DateTimeFormat('en', { timeZone: timezone, hour: 'numeric', minute: '2-digit' }).format(date)
  }
  return new Intl.DateTimeFormat('en', { timeZone: timezone, weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(date)
}

export function alarmDaysLabel(days) {
  const selected=[...new Set(days.map(Number))].sort((a,b)=>a-b)
  if(selected.join(',')==='1,2,3,4,5')return 'Weekdays'
  if(selected.join(',')==='0,6')return 'Weekends'
  return selected.map(day=>['Sun','Mon','Tue','Wed','Thu','Fri','Sat'][day]).join(', ')
}
