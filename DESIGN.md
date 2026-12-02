# Design Note

## Overview

```text
file -> Client -> TCP -> Server -> MessageProcessor -> UTF-8 file
                                                    -> TransactionParser -> SQLite
```

| Namespace     | Responsibility                                                  |
|---------------|-----------------------------------------------------------------|
| `IO`          | Complete reads and writes on PHP streams                        |
| `Protocol`    | Frame model and parsing, shared by client and server            |
| `Client`      | Forwards frames from a file to the server                       |
| `Server`      | Connection lifecycle; per-message processing                    |
| `Encoding`    | ISO-8859-2 to UTF-8                                             |
| `Transaction` | Transaction model and validation, independent of storage        |
| `Persistence` | Output file and SQLite                                          |

Dependencies are wired by hand in `bin/`. There is no framework, container or ORM.

## Technology

PHP was selected over Python, which was also considered and would suit the task well, because
PHP's native stream and encoding APIs satisfy the protocol requirements while allowing me to
leverage my professional experience with the language. Both applications are implemented as
standalone CLI processes, without a web framework.

The code runs on PHP 8.4.1+ and 8.5 and uses native stream sockets, `mbstring` and PDO SQLite.
SQLite needs no database server. PHPUnit and PHPStan are development dependencies only. Docker is a convenience;
the code does not depend on it.

## Protocol handling

- TCP is a byte stream. `StreamReader` repeats reads until it has the requested bytes or reaches
  EOF; `StreamWriter` does the same for partial writes.
- EOF before a header is a normal end. EOF inside a header or payload is an error.
- The length is validated before the payload is read.
- The client validates framing only and forwards the original bytes. It never decodes them.
- The server validates independently and does not trust the client.
- The client streams the file, so frames preceding a malformed one have already been sent.

## Assumptions

The assignment leaves these open.

| Topic                  | Decision                                                              |
|------------------------|-----------------------------------------------------------------------|
| `END`, `KRAJ`          | Control messages: written to the file, not stored, connection stays open. Only these exact words; other non-transactions are reported as invalid |
| Type and ID            | Non-empty Unicode letters and decimal digits, so Croatian IDs pass    |
| Amount                 | Optional sign, digits, optional `.` and digits. No exponent, comma, `NaN` |
| Currency               | Three uppercase ASCII letters or three digits (ISO 4217 alphabetic or numeric form). The code list is not checked; the samples use the retired `HRK` |
| Unstated business rules| Negative amounts and duplicate IDs are allowed                        |
| Line breaks in payload | Rejected, because they would break "one message per line"             |
| Output                 | Appended, LF line endings                                             |

## Persistence

- Amounts and IDs are stored as `TEXT`. This keeps `100.50` and leading zeros exactly; SQLite has
  no exact decimal type. The cost is that SQL cannot sum or sort amounts precisely.
- The server refuses an output path that resolves to the database or one of SQLite's side files,
  also through links, because appending text would corrupt it.
- `database/schema.sql` is the only schema definition and is applied at server start.
- Each message is written to the file first, then inserted. **The two are not atomic**: if the
  insert fails, the line stays in the file. The server reports it and closes the connection.
- The file is flushed after every message, but not `fsync`ed.
- An incomplete last line is never repaired or appended to, as that would hide a lost message or
  merge two. The server refuses such a file at startup, and after a failed write it refuses further
  appends until restarted.

## Errors and recovery

- After a framing error the next frame boundary is unknown, so the connection is closed.
- Invalid content inside a valid frame leaves the boundary intact, so processing continues.
- A failed connection never stops the server. Startup failures do, as does a failure to wait for
  new connections (an interruption by a signal excepted).
- Message contents are not logged, as payment data should not end up in logs.

## Concurrency and limitations

- One connection is served at a time. This preserves receive order and avoids concurrent writes;
  other clients wait in the TCP backlog.
- The timeout limits inactivity, not total duration: a client sending very slowly can occupy the
  server.
- Graceful shutdown takes effect between frames. While a read is blocked, PHP delays the signal
  handler, so shutdown can take up to the I/O timeout. Docker kills the container after 10 seconds;
  messages already processed are flushed and committed.
- There are no acknowledgements, so the client cannot know what was persisted.
- No TLS or authentication. The server listens on localhost by default.

## Testing

Unit tests cover boundary lengths, truncation, fragmented and partial I/O (with a scripted stream
wrapper, because TCP fragmentation cannot be forced), encoding at byte level, validation and
persistence failures. Integration tests run the real processes over TCP, including both samples,
recovery after errors, timeouts and shutdown.

## Possible production enhancements

Application-level acknowledgements with idempotent redelivery, a per-frame deadline, concurrent
connections with defined ordering, a database as the source of truth for the output file, TLS and
authentication.
