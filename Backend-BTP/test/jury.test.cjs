// Après npm run build : node --test test/jury.test.cjs
const test = require('node:test')
const assert = require('node:assert/strict')
const { JwtService } = require('@nestjs/jwt')
const { AuthService } = require('../dist/auth/auth.service')
test('DG uniquement, trois rôles fixes et échéance commune', async () => {
  process.env.JWT_SECRET = require('node:crypto').randomBytes(32).toString('hex')
  const jwt = new JwtService({ secret: process.env.JWT_SECRET, signOptions: { expiresIn:'8h' } })
  const roles = { cp:'chef_projet', client:'maitre_ouvrage_externe', ct:'conducteur_travaux' }
  const users = {
    findOneById: async role => ({role, actif:true}),
    findByEmailAvecMotDePasse: async email => ({email, id:email, actif:true, role:roles[email.split('@')[0]]})
  }
  const service = new AuthService(users, jwt, {})
  await assert.rejects(service.invitations('chef_projet'))
  const original = Date.now
  try {
  Date.now = () => Date.parse('2026-12-13T23:30:00Z')
  const codes = await service.invitations('directeur_general')
  assert.deepEqual(codes.map(x=>x.role), Object.values(roles))
  assert.equal(codes[0].exp*1000,Date.parse('2026-12-17T20:00:00Z'))
  for (const { code } of codes) assert.equal(Number(code.split('.')[1])*1000, Date.parse('2026-12-16T20:00:00Z'))
  Date.now = () => Date.parse('2026-12-16T10:00:00Z')
  assert.deepEqual(await service.invitations('directeur_general'), codes)
  for (const item of codes) await service.rejoindre(item.code)
  Date.now = () => Date.parse('2026-12-17T19:59:59Z')
  const tokens = []
    for(const { code, role, exp } of codes) {
      const session = await service.rejoindre(code)
      tokens.push(session.access_token)
      const payload = jwt.verify(session.access_token)
      assert.equal(payload.exp,exp)
      assert.equal(payload.role,role)
      assert.equal(payload.jury,true)
      await assert.rejects(service.rejoindre(code.slice(0,-2)+'!!'))
    }
    await assert.rejects(service.rejoindre('1'+codes[0].code.slice(1)))
    Date.now = () => codes[0].exp*1000
    await assert.rejects(service.rejoindre(codes[0].code))
    await assert.rejects(service.invitations('directeur_general'))
    for (const token of tokens) assert.throws(() => jwt.verify(token), /expired/)
  } finally { Date.now = original }
})
