/**
 * Nothing here is for the public any more.
 *
 * The storefront was retired in December 2026 - novelsolar.com (WordPress) is
 * the shop and carries its own robots.txt and sitemap. What this deployment
 * serves is the API, the admin console and a few staff forms, none of which
 * belongs in a search index. The sitemap route was removed with the pages it
 * listed.
 */
export default defineEventHandler((event) => {
  setHeader(event, 'Content-Type', 'text/plain; charset=utf-8')
  return ['User-agent: *', 'Disallow: /', ''].join('\n')
})
