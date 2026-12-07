import test from 'node:test'
import assert from 'node:assert/strict'
import { api, setToken, getToken, clearToken } from '../src/lib/api.js'

test('یک توکن مشترک در درخواست‌های API ارسال می‌شود', async () => {
  const originalFetch = globalThis.fetch
  let captured = null
  try {
    setToken('shared-session-token')
    globalThis.fetch = async (url, options) => {
      captured = { url, options }
      return {
        status: 200,
        ok: true,
        json: async () => ({ success: true, data: { is_admin: true, permissions: ['admin.dashboard.view'] }, meta: null }),
      }
    }

    const result = await api.get('/me/permissions')
    assert.equal(getToken(), 'shared-session-token')
    assert.equal(captured.url, '/api/v1/me/permissions')
    assert.equal(captured.options.headers.Authorization, 'Bearer shared-session-token')
    assert.equal(result.is_admin, true)
  } finally {
    clearToken()
    globalThis.fetch = originalFetch
  }
})

test('کلاینت پاسخ خارج از envelope استاندارد را رد می‌کند', async () => {
  const originalFetch = globalThis.fetch
  try {
    clearToken()
    globalThis.fetch = async () => ({
      status: 200,
      ok: true,
      json: async () => ({ permissions: [] }),
    })

    await assert.rejects(() => api.get('/me/permissions'), (error) => error.code === 'INVALID_API_ENVELOPE')
  } finally {
    globalThis.fetch = originalFetch
  }
})
