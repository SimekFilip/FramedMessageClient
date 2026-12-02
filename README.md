# Framed Message Client/Server

A command-line TCP client and server for length-prefixed messages.

The client reads frames from a binary file and forwards them unchanged. The server decodes each
payload from ISO-8859-2, appends it to a UTF-8 text file (one message per line) and stores
transactions in SQLite. Design decisions and assumptions are described in [DESIGN.md](DESIGN.md).

## Protocol

| Part    | Size           | Content                                     |
|---------|----------------|---------------------------------------------|
| Header  | 2 bytes        | Payload length, unsigned big-endian         |
| Payload | 1 - 4096 bytes | ISO-8859-2 text                             |

A transaction message is `TYPE|ID|AMOUNT|CURRENCY`. `END` and `KRAJ` are control messages: they
are written to the output file but not to the database.

## Requirements

Either **Docker** with Docker Compose (the image uses PHP 8.5), or **PHP 8.4.1+ or 8.5** (`mbstring`,
`pdo_sqlite`) with Composer.
The `pcntl` extension is optional and enables graceful shutdown. There are no third-party runtime
packages.

## Quick start with Docker

If your user or group ID is not 1000, run this first, so that files in `var/` belong to you:

```bash
export DOCKER_UID=$(id -u) DOCKER_GID=$(id -g)
```

```bash
docker compose build
docker compose up -d server
docker compose logs server          # wait for "Server listening"
```

```bash
docker compose run --rm client --input=samples/sample-input-ascii.bin
docker compose run --rm client --input=samples/sample-input-hr.bin
```

A client can finish before the server has stored what it sent. Before inspecting the results, check
that the server has finished **both** connections:

```bash
docker compose logs server
```

There must be two `Connection closed` lines, each ending in `frames processed: 3`, and no `ERROR`
lines. If a line is still missing, run the command again. Then:

```bash
cat var/transactions.txt
docker compose run --rm dev composer install   # once; see "Tests and static analysis"
docker compose run --rm dev php bin/list-transactions.php
docker compose down
```

To send your own file, put it into `samples/`, which is mounted into the client container.
The server port is reachable only from the Compose network.

Locally, these steps have been run only with the legacy `docker-compose` **1.29.2**, by using that
command name instead of `docker compose`. Other legacy versions are untested. With 1.29.2, run
`docker-compose down` before `up` after rebuilding the image, as recreating a container can fail on
newer Docker Engines.

## Quick start with native PHP

```bash
composer install --no-dev
php bin/server.php
```

In a second terminal:

```bash
php bin/client.php --input=samples/sample-input-ascii.bin
php bin/client.php --input=samples/sample-input-hr.bin
```

A client can finish before the server has stored what it sent. Wait until the server terminal shows
two `Connection closed` lines, each ending in `frames processed: 3`, and no `ERROR` lines. Then, in
the second terminal:

```bash
cat var/transactions.txt
php bin/list-transactions.php
```

## Expected output

Starting with no earlier output file or database, after both samples `var/transactions.txt`
contains:

```text
PAYMENT|12345|100.50|HRK
REFUND|98765|42.00|EUR
END
UPLATA|ČĆŽŠĐ|100.50|HRK
STORNO|žćčšđ|42.00|EUR
KRAJ
```

The database then holds the four transactions.

## Resetting generated data

The server appends to both the output file and the database across runs. To start over, **stop the
server first**: a running server may keep writing to a file that has been deleted, and removing a
database that is in use is unsafe.

With Docker:

```bash
docker compose down
rm -f var/transactions.txt var/transactions.db
docker compose up -d server
```

With native PHP, stop the server with `Ctrl+C`, then:

```bash
rm -f var/transactions.txt var/transactions.db
php bin/server.php
```

If you chose other paths with `--output` or `--db`, delete those files instead.

## Configuration

Options use the form `--name=value`. Each script also accepts `--help` (except
`list-transactions.php`, which only takes `--db`).

### Server (`bin/server.php`)

| Option         | Default               | Description                                   |
|----------------|-----------------------|-----------------------------------------------|
| `--host`       | `127.0.0.1`           | Listen address (`0.0.0.0` in Docker)          |
| `--port`       | `9000`                | Listen port; `0` picks a free one             |
| `--output`     | `var/transactions.txt`| UTF-8 output file; its directory must exist   |
| `--db`         | `var/transactions.db` | SQLite database; created if missing           |
| `--io-timeout` | `30`                  | Seconds a connected client may stay silent    |

`--output` and `--db` must be plain file paths (not URIs) that refer to different files.

Exit codes: `0` stopped by `SIGINT`/`SIGTERM`, `1` startup or listening failure, `2` invalid arguments.

### Client (`bin/client.php`)

| Option              | Default               | Description          |
|---------------------|-----------------------|----------------------|
| `--input`           | required              | Binary input file    |
| `--host`            | `127.0.0.1` (`server` in Docker) | Server host |
| `--port`            | `9000`                | Server port          |
| `--connect-timeout` | `5`                   | Seconds              |
| `--io-timeout`      | `30`                  | Send timeout, seconds |

Exit codes: `0` all frames sent, `1` input or network error, `2` invalid arguments.

Exit code `0` means the frames were **sent**. The protocol has no acknowledgements, so check the
server log to learn whether they were processed.

## Error handling

| Situation                                | Behaviour                                           |
|------------------------------------------|-----------------------------------------------------|
| Truncated header or payload, bad length  | Client exits with `1`; server closes the connection |
| Client silent longer than the timeout    | Server closes the connection                        |
| Invalid transaction                      | Written to the file, not to the database; continues |
| Message containing a line break          | Skipped entirely; continues                         |
| File or database write failure           | Server closes the connection                        |

After a failed write to the output file, the server stores nothing more until it is restarted.
It also refuses to start if a non-empty output file does not end with a line feed. In that case,
check the last line, then fix, move or delete the file.

The server keeps running after any connection error. Logs go to standard error.

## Tests and static analysis

Docker:

```bash
docker compose run --rm dev composer install
docker compose run --rm dev composer check    # PHPUnit and PHPStan (level 8)
```

Native:

```bash
composer install
composer check
```

`composer test:unit` and `composer test:integration` run one suite. Integration tests start real
server and client processes on a free local port and use temporary files.

## Project structure

```text
bin/          entry points: client, server, database listing
src/          application code (Cli, Client, Server, Protocol, IO, Encoding,
              Transaction, Persistence, Logging)
database/     schema.sql, the database definition
samples/      sample input files
tests/        unit and integration tests
var/          runtime output (not versioned)
```
