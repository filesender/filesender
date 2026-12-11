# FileSender in containers, for production

`docker/surf` is an example from the SURF deployment, it is explicitly not meant
to be run as it is. This directory is the other thing: a small stack an
administrator can put on a server, upgrade, back up, and reason about.

It starts three services:

- `app`, nginx and php-fpm in one container, serving on port 8080
- `cron`, the same image, running `scripts/task/cron.php` in a loop
- `db`, MariaDB 11.4, no published port, healthchecked

Both services are healthchecked. The application probe asks `/status.php`, which
reports whether the database and the storage are actually usable, and falls back
to the front page only when that endpoint is absent, which is the case on
releases older than 3.17. A 503 from it is treated as a failure and not hidden
by the fallback, so a container with a lost database turns unhealthy instead of
staying green.

Files and logs live in named volumes, the configuration is generated from the
environment at container start, and nothing in the image is written by hand.


A second copy of this stack on the same machine needs its own project name,
otherwise compose adopts the running one and recreates its containers:
`docker compose -p fs-test up -d`. The project name is fixed in the compose
file, so this only matters when two copies share a host.

## Requirements

- Docker with the compose plugin, on a host that terminates TLS. The stack
  speaks plain HTTP on 127.0.0.1, put Traefik, nginx or Caddy in front of it.
- A hostname that resolves to the host, and enough disk in the `files` volume
  for the transfers you allow.

## Quick start

```sh
cp .env.example .env
$EDITOR .env                    # database password, site_url, mail, auth
docker compose up -d --build
docker compose logs -f app
```

The first start creates the schema. `SITE_URL` must be the address users type
in the browser including the scheme, everything in the mails and in the REST
links is built from it. A wrong `site_url` is the most common cause of broken
download links and of the "identifiants manquants" error on multi file
downloads.

## Configuration

Everything that has an environment variable is rendered into
`config/config.php` at start, see `config/render-config.php`. That covers the
site identity, the database, the mail sender, the authentication type and the
transfer limits.

Everything else belongs in `config-extra.php` next to the compose file. It is
mounted read only and its array is merged over the generated configuration:

```php
<?php
return array(
    'auth_sp_type' => 'saml',
    'auth_sp_saml_simplesamlphp_location' => '/opt/simplesamlphp/lib/_autoload.php',
    'auth_sp_saml_authentication_source'  => 'default-sp',
    'storage_type' => 'cloud_s3',
    'cloud_s3_bucket' => 'filesender',
    'cloud_s3_region' => 'eu-central-1',
);
```

For SAML, mount a SimpleSAMLphp installation and its configuration into the
container and point `auth_sp_saml_simplesamlphp_location` at it. The image does
not ship SimpleSAMLphp, because the SP configuration is site specific anyway.

## TLS

The container published `127.0.0.1:8080`. With nginx in front:

```nginx
server {
    listen 443 ssl http2;
    server_name files.example.org;
    client_max_body_size 4g;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
        proxy_request_buffering off;
        proxy_read_timeout 3600s;
    }
}
```

`proxy_request_buffering off` matters for large uploads, without it nginx
buffers the whole body to disk before the request reaches FileSender.

## Mail

FileSender sends through the system mailer. The image carries msmtp and writes
`/etc/msmtprc` from `SMTP_*` and `MAIL_FROM` at start, so a relay is a matter of
six environment variables. If `SMTP_HOST` is empty the container relies on
whatever you mount, which is rarely what you want.

## Backups

Two things have to be saved: the database and the `files` volume.

```sh
docker compose exec -T db mariadb-dump -u root -p"$DB_ROOT_PASSWORD" "$DB_NAME" | gzip > filesender-$(date +%F).sql.gz
docker run --rm -v filesender_files:/data -v "$PWD":/backup alpine tar czf /backup/files-$(date +%F).tar.gz -C /data .
```

Restoring means dropping the database, importing the dump and unpacking the
volume while the stack is stopped. Do not restore the files volume without the
matching database, the transfer records point at chunks by name.

## Upgrading

```sh
sed -i 's/^FILESENDER_VERSION=.*/FILESENDER_VERSION=3.17/' .env
docker compose build --pull
docker compose up -d
```

The database upgrade runs in the entrypoint of the `app` container, it is
idempotent and safe to run on every start. Take a database dump before the
version jump anyway.

## What this is not

- No images are published to a registry. The compose file builds locally, on
  purpose, so that a deployment pins the source and the build is auditable.
- No high availability. One app container, one database. Session state lives in
  the container, scaling out needs a shared session store first.
- No SimpleSAMLphp inside the image, see above.

## Security notes

- The database is not reachable from outside the compose network.
- The config file is generated with mode 0640 and owned by the web user.
- `expose_php` is off, `session.cookie_secure` and `SameSite=Strict` are on,
  HSTS is sent by nginx. All of that assumes real TLS in front, do not run this
  on plain HTTP on a public address.
