// LINE Messaging API push
const https = require('https');

function _push({ token, to, text }) {
  const body = JSON.stringify({
    to,
    messages: [{ type: 'text', text }],
  });

  const opts = {
    hostname: 'api.line.me',
    path: '/v2/bot/message/push',
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'Authorization': `Bearer ${token}`,
      'Content-Length': Buffer.byteLength(body),
    },
  };

  return new Promise((resolve, reject) => {
    const req = https.request(opts, (res) => {
      let data = '';
      res.on('data', c => data += c);
      res.on('end', () => {
        if (res.statusCode >= 200 && res.statusCode < 300) {
          resolve({ status: res.statusCode, body: data });
        } else {
          reject(new Error(`LINE API ${res.statusCode}: ${data}`));
        }
      });
    });
    req.on('error', reject);
    req.write(body);
    req.end();
  });
}

async function pushToLine({ token, groupId, text }) {
  if (!token || !groupId) throw new Error('LINE_CHANNEL_TOKEN และ LINE_GROUP_ID ต้องตั้งใน .env');
  return _push({ token, to: groupId, text });
}

/**
 * ส่ง alert ไป admin (user ID) — ถ้าไม่ตั้ง LINE_ADMIN_USER_ID จะ fallback ไป group เดิม
 * (ใช้สำหรับแจ้ง session หมดอายุ / script error)
 */
async function pushAdminAlert({ token, adminUserId, groupId, text }) {
  if (!token) throw new Error('LINE_CHANNEL_TOKEN missing');
  const target = adminUserId || groupId;
  if (!target) throw new Error('ตั้ง LINE_ADMIN_USER_ID หรือ LINE_GROUP_ID อย่างน้อย 1 ตัวใน .env');
  return _push({ token, to: target, text });
}

module.exports = { pushToLine, pushAdminAlert };
