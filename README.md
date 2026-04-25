# CAT Computer Point — Public API

Lightweight Laravel 9 app that exposes public endpoints for **catcomputerpoint.com** to:

- Submit demo-booking leads (`POST /api/leads`)
- Read the currently-active offer banner (`GET /api/website-banner`)
- Read the currently-active pop-up modal (`GET /api/website-modal`)
- Read the active course list for dropdowns (`GET /api/courses`)

This app **shares the database** with the ramcat admin and the faculty app
(`catcoc4l_newcatdb`). It does not own schema; all DDL lives in ramcat.

Intended deployment host: `api.catcomputerpoint.com`.

---

## 1. Local setup

```bash
cd api
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```env
DB_HOST=127.0.0.1
DB_DATABASE=catcoc4l_newcatdb
DB_USERNAME=...
DB_PASSWORD=...

CORS_ALLOWED_ORIGINS=https://catcomputerpoint.com,https://www.catcomputerpoint.com
RAMCAT_PUBLIC_URL=https://admin.catcomputerpoint.com
API_ADMIN_TOKEN=<generate a 32-char random string>

# Optional
RECAPTCHA_SECRET=<your reCAPTCHA v3 secret>
```

Then:

```bash
php artisan serve --port=8001
curl http://127.0.0.1:8001/api/ping
```

You should get:

```json
{ "success": true, "service": "catcomputerpoint-api", "time": "2026-04-23T..." }
```

---

## 2. Production deployment (api.catcomputerpoint.com)

### 2a. Server layout

Drop this entire `api/` directory onto the server at e.g. `/var/www/api/`.

Point the `api.catcomputerpoint.com` Apache/Nginx vhost's **document root** at
`/var/www/api/public/`.

### 2b. Apache vhost snippet
```apache
<VirtualHost *:443>
    ServerName api.catcomputerpoint.com
    DocumentRoot /var/www/api/public

    <Directory /var/www/api/public>
        AllowOverride All
        Require all granted
    </Directory>

    SSLEngine on
    SSLCertificateFile      /etc/letsencrypt/live/api.catcomputerpoint.com/fullchain.pem
    SSLCertificateKeyFile   /etc/letsencrypt/live/api.catcomputerpoint.com/privkey.pem
</VirtualHost>
```

### 2c. Nginx snippet
```nginx
server {
    listen 443 ssl http2;
    server_name api.catcomputerpoint.com;
    root /var/www/api/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

### 2d. One-time server setup
```bash
cd /var/www/api
composer install --no-dev --optimize-autoloader
cp .env.example .env    # fill in the prod values
php artisan key:generate
chmod -R 775 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
php artisan config:cache
php artisan route:cache
```

### 2e. Does it need migrations?

No. The `website_banners` and `website_modals` tables are created by ramcat's
migration (`2026_04_23_000001_create_website_banners_and_modals.php`). This API
app only reads and writes existing tables.

---

## 3. Endpoint reference

All responses are JSON. All errors follow this shape:

```json
{ "success": false, "message": "...", "errors": { ... } }
```

### `GET /api/ping`
Health check. Returns `{"success": true, "service": "catcomputerpoint-api", "time": "..."}`.

### `GET /api/courses`
List of courses (for populating the lead-form dropdown). Response:

```json
{
  "success": true,
  "data": [
    { "id": 1, "course_name": "C Language" },
    { "id": 2, "course_name": "Python" }
  ]
}
```

### `GET /api/website-banner`
Currently-live banner (subject to `is_enabled=1`, `start_date` / `end_date`). If
nothing is live, `data` is `null`.

```json
{
  "success": true,
  "data": {
    "id": 7,
    "text": "Summer offer — 25% off. Ends 30 April.",
    "link": "https://catcomputerpoint.com/offers/summer",
    "link_label": "Learn more",
    "bg_color": "#fa8f0d",
    "text_color": "#ffffff",
    "dismissible": true,
    "end_date": "2026-04-30"
  }
}
```

### `GET /api/website-modal`
Currently-live modal. `image_url` is an absolute URL that points to the ramcat
admin's storage.

```json
{
  "success": true,
  "data": {
    "id": 3,
    "title": "Summer offer",
    "image_url": "https://admin.catcomputerpoint.com/storage/website/modals/1682...jpg",
    "content": "<p>Enroll before 30 April for 25% off on all courses.</p>",
    "cta_text": "Book a free demo",
    "cta_link": "https://catcomputerpoint.com/book-demo",
    "show_frequency": "once_per_day",
    "end_date": "2026-04-30"
  }
}
```

### `POST /api/leads`
Rate-limited to **10/minute per IP**. Creates a row in the shared `leads` table
with `source` defaulting to `website`. De-duplicates against `(mobile,
interested_course_id)` within the last 6 hours (updates the existing row
instead of creating a new one).

**Request:**
```json
{
  "name": "Rahul Kumar",
  "mobile": "9876543210",
  "alt_mobile": "9876543211",
  "email": "rahul@example.com",
  "interested_course_id": 5,
  "message": "Interested in the evening batch",
  "source": "website",
  "utm_source": "google-ads",
  "utm_campaign": "summer-2026",
  "recaptcha_token": "..."    // optional, required only if RECAPTCHA_SECRET is configured
}
```

**Response:**
```json
{
  "success": true,
  "lead_id": 142,
  "message": "Thank you — we'll call you shortly."
}
```

**Validation:** `name` required (max 100), `mobile` required (exactly 10
digits), `email` optional, `interested_course_id` must exist if supplied,
`source` restricted to `website|google_ads|facebook|instagram|referral|other`.

### `GET /api/leads` (protected)
Needs an admin token. Send as `X-Admin-Token` header or `?admin_token=...`
query param.

```bash
curl -H "X-Admin-Token: $API_ADMIN_TOKEN" https://api.catcomputerpoint.com/api/leads?limit=20
```

Response:
```json
{
  "success": true,
  "count": 20,
  "data": [ { "id": 142, "name": "...", ... }, ... ]
}
```

---

## 4. Website integration cookbook

### 4a. Top banner (vanilla JS)

```html
<div id="siteBanner" style="display:none"></div>
<script>
fetch('https://api.catcomputerpoint.com/api/website-banner')
  .then(r => r.json())
  .then(res => {
    if (!res.data) return;
    const b = res.data;
    const el = document.getElementById('siteBanner');
    el.innerHTML =
      '<span>' + b.text + '</span>' +
      (b.link ? ' <a href="' + b.link + '" style="color:inherit;margin-left:10px;text-decoration:underline">'
               + (b.link_label || 'Learn more') + ' →</a>' : '') +
      (b.dismissible ? ' <button onclick="document.getElementById(\'siteBanner\').remove()" style="background:transparent;border:none;color:inherit;float:right;font-size:18px;cursor:pointer">×</button>' : '');
    el.style.cssText = 'padding:10px 16px;font-weight:600;font-size:14px;text-align:center;background:'
      + b.bg_color + ';color:' + b.text_color + ';';
    el.style.display = 'block';
  });
</script>
```

### 4b. Pop-up modal

```html
<script>
fetch('https://api.catcomputerpoint.com/api/website-modal')
  .then(r => r.json())
  .then(res => {
    if (!res.data) return;
    const m = res.data;

    // Frequency gating.
    const key = 'cat_modal_' + m.id;
    const freq = m.show_frequency;
    if (freq === 'once_per_session' && sessionStorage.getItem(key)) return;
    if (freq === 'once_per_day') {
      const last = localStorage.getItem(key);
      if (last && (Date.now() - +last) < 86400000) return;
    }

    const wrap = document.createElement('div');
    wrap.innerHTML =
      '<div style="position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px" onclick="if(event.target===this)this.remove()">' +
        '<div style="background:#fff;border-radius:12px;max-width:480px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.3)">' +
          (m.image_url ? '<img src="' + m.image_url + '" style="display:block;width:100%">' : '') +
          '<div style="padding:22px">' +
            (m.title ? '<h3 style="margin:0 0 8px;font-size:20px;font-weight:800">' + m.title + '</h3>' : '') +
            (m.content ? '<div style="font-size:14px;color:#475569">' + m.content + '</div>' : '') +
            (m.cta_text ? '<a href="' + m.cta_link + '" style="display:inline-block;margin-top:14px;padding:10px 20px;background:#fa8f0d;color:#fff;border-radius:8px;font-weight:700;text-decoration:none">' + m.cta_text + '</a>' : '') +
          '</div>' +
          '<button onclick="this.closest(\'[style*=fixed]\').remove()" style="position:absolute;top:10px;right:12px;background:rgba(255,255,255,.9);border:none;font-size:20px;cursor:pointer;border-radius:50%;width:32px;height:32px">×</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(wrap);

    if (freq === 'once_per_session') sessionStorage.setItem(key, '1');
    if (freq === 'once_per_day')     localStorage.setItem(key, Date.now().toString());
  });
</script>
```

### 4c. Demo-booking form submit

```html
<form id="bookDemoForm" onsubmit="return submitDemo(event)">
  <input name="name"   required placeholder="Your name">
  <input name="mobile" required pattern="\d{10}" placeholder="10-digit mobile">
  <input name="email"  type="email" placeholder="Email (optional)">
  <select name="interested_course_id" id="courseSel"></select>
  <textarea name="message" placeholder="Message (optional)"></textarea>
  <button type="submit">Book a free demo</button>
</form>
<script>
// Populate course dropdown on load.
fetch('https://api.catcomputerpoint.com/api/courses').then(r => r.json()).then(res => {
  const s = document.getElementById('courseSel');
  s.innerHTML = '<option value="">— Interested course —</option>' +
    res.data.map(c => `<option value="${c.id}">${c.course_name}</option>`).join('');
});

async function submitDemo(ev) {
  ev.preventDefault();
  const fd = new FormData(ev.target);
  const payload = Object.fromEntries(fd.entries());
  if (!payload.interested_course_id) delete payload.interested_course_id;

  const r = await fetch('https://api.catcomputerpoint.com/api/leads', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
    body: JSON.stringify(payload),
  });
  const res = await r.json();
  if (res.success) alert(res.message);
  else             alert(res.message + ': ' + JSON.stringify(res.errors || {}));
  return false;
}
</script>
```

---

## 5. Security checklist

- [x] CORS locked to the website's origins in `.env`
- [x] POST /leads rate-limited to 10 / min / IP
- [x] Read endpoints rate-limited to 60 / min / IP
- [x] Admin endpoints gated by `X-Admin-Token`
- [x] APP_DEBUG=false in production
- [x] HTTPS enforced (cert via Let's Encrypt)
- [ ] *Optional:* reCAPTCHA v3 on the public form (set `RECAPTCHA_SECRET`)
- [ ] *Optional:* firewall allowlist for GET /leads so only your CRM calls it

---

## 6. Monitoring

- Logs: `storage/logs/laravel.log`
- Health: `GET /api/ping` returns a timestamp — hook this into your uptime monitor
- Admin panel: watch new leads in ramcat at `/leads`
