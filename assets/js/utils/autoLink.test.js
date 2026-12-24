import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { autoLink, extractUrls } from './autoLink.js'

/** A message body as the API sends it: what was typed, escaped as `TextToHtml` does it. */
function asSentByTheApi(typed) {
  return typed
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;')
    .replaceAll('\n', '<br />\n')
}

describe('autoLink', () => {
  it('wraps a bare URL in an anchor that opens safely', () => {
    assert.equal(
      autoLink('voir https://musicall.com/publications'),
      'voir <a href="https://musicall.com/publications" target="_blank" rel="noopener">https://musicall.com/publications</a>'
    )
  })

  it('leaves text without a URL untouched', () => {
    assert.equal(autoLink('on répète mardi'), 'on répète mardi')
  })

  it('returns an empty string for nothing at all', () => {
    assert.equal(autoLink(''), '')
    assert.equal(autoLink(null), '')
    assert.equal(autoLink(undefined), '')
  })

  it('stops at a tag boundary rather than swallowing the line break after it', () => {
    // The server turns newlines into `<br />` before this runs, so a URL ending a line sits right
    // against a tag. `[^\s<]` is what keeps the tag out of the href.
    assert.equal(
      autoLink('https://musicall.com<br />suite'),
      '<a href="https://musicall.com" target="_blank" rel="noopener">https://musicall.com</a><br />suite'
    )
  })

  it('keeps the whole query string of a URL', () => {
    assert.equal(
      autoLink(asSentByTheApi('https://youtu.be/watch?v=abc&list=PL1&t=10')),
      '<a href="https://youtu.be/watch?v=abc&amp;list=PL1&amp;t=10" target="_blank" rel="noopener">https://youtu.be/watch?v=abc&amp;list=PL1&amp;t=10</a>'
    )
  })

  it('links a URL written between angle brackets or quotes, and leaves them around it', () => {
    const link = '<a href="https://a.test/x" target="_blank" rel="noopener">https://a.test/x</a>'

    assert.equal(autoLink(asSentByTheApi('voir <https://a.test/x> !')), `voir &lt;${link}&gt; !`)
    assert.equal(
      autoLink(asSentByTheApi('voir "https://a.test/x" !')),
      `voir &quot;${link}&quot; !`
    )
    assert.equal(autoLink(asSentByTheApi('https://a.test/x<3')), `${link}&lt;3`)
  })

  it('keeps an entity somebody typed in a URL as the characters it is made of', () => {
    assert.equal(
      autoLink(asSentByTheApi('https://a.test/?q=1&gt;2')),
      '<a href="https://a.test/?q=1&amp;gt;2" target="_blank" rel="noopener">https://a.test/?q=1&amp;gt;2</a>'
    )
  })

  it('links a URL next to a mention without touching the mention', () => {
    const mention = '<span class="chat-mention">@lea</span>'

    assert.equal(
      autoLink(`&lt;${mention}&gt; https://a.test/${mention}`),
      `&lt;${mention}&gt; <a href="https://a.test/" target="_blank" rel="noopener">https://a.test/</a>${mention}`
    )
  })

  it('builds the same anchor whatever character is typed in a URL', () => {
    for (let code = 1; code < 256; code++) {
      const character = String.fromCharCode(code)
      const linked = autoLink(asSentByTheApi(`https://a.test/a${character}title=b${character}c`))

      // The anchor is the only tag but the line breaks, and `href` is all the text decides of it.
      const tags = linked.match(/<[^>]*>/g).filter((tag) => tag !== '<br />')
      assert.equal(tags.length, 2, `character ${code}`)
      assert.match(
        tags[0],
        /^<a href="https:\/\/a\.test\/a[^"<>]*" target="_blank" rel="noopener">$/
      )
      assert.equal(tags[1], '</a>')
    }
  })

  it('links every URL in the message, not only the first', () => {
    const linked = autoLink('https://a.test et https://b.test')

    assert.equal(linked.match(/<a /g)?.length, 2)
  })

  it('does not touch a scheme it cannot vouch for', () => {
    assert.equal(autoLink('javascript:alert(1)'), 'javascript:alert(1)')
    assert.equal(autoLink('ftp://files.test/x'), 'ftp://files.test/x')
  })
})

describe('extractUrls', () => {
  it('returns every URL of a message body, in the order they appear', () => {
    assert.deepEqual(extractUrls('voir https://a.test/x puis https://b.test/y'), [
      'https://a.test/x',
      'https://b.test/y'
    ])
  })

  it('ends a URL where the anchor ends it, at the tag boundary', () => {
    assert.deepEqual(extractUrls('https://a.test<br />suite'), ['https://a.test'])
  })

  it('ends a URL at the angle bracket or the quote typed after it', () => {
    assert.deepEqual(extractUrls(asSentByTheApi('<https://a.test/x> "https://b.test/y?z=1&t=2"')), [
      'https://a.test/x',
      'https://b.test/y?z=1&amp;t=2'
    ])
  })

  it('finds nothing where there is no scheme it can vouch for', () => {
    assert.deepEqual(extractUrls('on répète mardi'), [])
    assert.deepEqual(extractUrls('javascript:alert(1)'), [])
    assert.deepEqual(extractUrls('//a.test/x'), [])
  })

  it('comes back empty rather than throwing for anything that is not a string', () => {
    // It runs on every message render, so a surprising payload must not blank the whole list.
    assert.deepEqual(extractUrls(''), [])
    assert.deepEqual(extractUrls(null), [])
    assert.deepEqual(extractUrls(undefined), [])
    assert.deepEqual(extractUrls(42), [])
    assert.deepEqual(extractUrls({}), [])
  })
})
