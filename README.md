# Demo Blogs

Vue 3 + PHP admin application with JWT access tokens, refresh tokens, login captcha, Pinia, Vue Router, Bootstrap 5.3.9, and MySQL database `demo_blogs`.

The frontend loads Vue 3 from a CDN. Node.js is not required.

## Requirements

- PHP 8.2+
- Composer
- MySQL
- A modern browser

## Setup

1. Update database credentials in `backend/.env` if needed.
2. Install PHP dependencies and create the demo database from `db/demo_blogs.sql`:

```bash
cd backend
composer install
php bin/setup.php
```

You can also import the SQL file directly:

```bash
mysql -u root -p < db/demo_blogs.sql
```

3. Start the application:

```bash
php -S 127.0.0.1:8081 -t public public/router.php
```

4. Open [http://127.0.0.1:8081](http://127.0.0.1:8081)

## Demo accounts

| Role | Email | Password |
| --- | --- | --- |
| Admin | admin@demo-blogs.local | Admin@12345 |
| User | jane@demo-blogs.local | User@12345 |

## Permissions

- Signed-in users can view records and create new ones in the modules assigned to them.
- Administrators can edit and delete records, assign module access, and manage the REST API.
- Jane Writer starts with Dashboard, Image Gallery, and Posts.

## Menu

- Dashboard
- Image Gallery CRUD with categories
- Gallery Categories
- Posts with feature image CRUD, date filter, and WYSIWYG editor
- Users CRUD with module access
- Settings CRUD
- REST API administration

## REST API

The versioned service is available at `/api/v1`.

Administrators can enable or disable the service and the gallery/posts modules, then create API tokens from **REST API**.

Send either header:

```http
X-Api-Key: dbk_your_token
Authorization: Bearer dbk_your_token
```

| Method | Endpoint | Access |
| --- | --- | --- |
| GET | `/api/v1` | Public service status |
| GET | `/api/v1/gallery/categories` | Gallery module |
| GET | `/api/v1/gallery` | Gallery module |
| GET | `/api/v1/gallery/{id}` | Gallery module |
| POST | `/api/v1/gallery` | Write token or signed-in user with gallery access |
| PUT/DELETE | `/api/v1/gallery/{id}` | Admin or write token |
| GET | `/api/v1/posts` | Posts module |
| GET | `/api/v1/posts/{id}` | Posts module |
| POST | `/api/v1/posts` | Write token or signed-in user with posts access |
| PUT/DELETE | `/api/v1/posts/{id}` | Admin or write token |

Gallery list filters: `q`, `category_id`, `category`.
Posts list filters: `q`, `status`, `date_from`, `date_to`.
# demo_vue_pro
