export const jsonbColumn = {
  prepare: (value: unknown) => {
    if (value === null || value === undefined) {
      return null
    }
    return JSON.stringify(value)
  },
  consume: (value: unknown) => {
    if (typeof value === 'string') {
      try {
        return JSON.parse(value)
      } catch {
        return value
      }
    }
    return value
  },
}
