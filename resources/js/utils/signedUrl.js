export async function fetchSignedUrl(name, params = {}) {
  const response = await $api('/signed-url', {
    method: 'POST',
    body: { name, params },
  })

  if (!response?.url) {
    throw new Error('Gagal membuat tautan unduhan bertanda tangan.')
  }

  return response.url
}

export async function openSignedUrl(name, params = {}, target = '_blank') {
  const url = await fetchSignedUrl(name, params)
  window.open(url, target)

  return url
}
