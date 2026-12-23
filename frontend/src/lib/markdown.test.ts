import { describe, expect, it } from 'vitest'
import { parseMarkdown } from './markdown'

describe('parseMarkdown', () => {
  it('sigue la numeración cuando un bloque de código parte la lista', () => {
    const b = parseMarkdown('1. Uno\n2. Dos:\n\n```php\n# no es título\n\n1. ni lista\n```\n\n3. Tres')
    expect(b).toEqual([
      { type: 'ol', start: 1, items: ['Uno', 'Dos:'] },
      { type: 'code', text: '# no es título\n\n1. ni lista' },
      { type: 'ol', start: 3, items: ['Tres'] },
    ])
  })

  it('une las líneas de un mismo párrafo y separa los demás bloques', () => {
    expect(parseMarkdown('uno\ndos\n\n## Título\n- a\n- b\n\ntres')).toEqual([
      { type: 'p', text: 'uno dos' },
      { type: 'h', text: 'Título' },
      { type: 'ul', items: ['a', 'b'] },
      { type: 'p', text: 'tres' },
    ])
  })

  it('no se cuelga con un bloque de código sin cerrar', () => {
    expect(parseMarkdown('```\nabc')).toEqual([{ type: 'code', text: 'abc' }])
  })
})
