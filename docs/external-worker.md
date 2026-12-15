<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# External worker tasks

[Documentation index](README.md) · [Package README](../README.md)

A `<serviceTask flowable:type="external-worker" flowable:topic="…">` inverts the direction of an integration: the engine calls nothing, it puts a job on a topic and waits. That removes both problems a `flowable:type="http"` task has: there is no inbound route from the engine to the application, and **no credential in the deployment artifact** (the `.bar` usually lives in git; here the *worker* authenticates).

## Writing a handler

Implement `Dmstr\Flowable\Worker\ExternalWorkerHandlerInterface`. The interface is autoconfigured (tag `flowable.external_worker_handler`), so no attribute and no service entry is needed:

```php
use Dmstr\Flowable\Worker\ExternalWorkerHandlerInterface;
use Dmstr\Flowable\Worker\ExternalWorkerJob;
use Dmstr\Flowable\Worker\ExternalWorkerOutcome;

final class InvoiceHandler implements ExternalWorkerHandlerInterface
{
    public function topics(): array { return ['invoice-export']; }

    public function handle(ExternalWorkerJob $job): ExternalWorkerOutcome
    {
        $id = $job->variable('invoiceId');

        return ExternalWorkerOutcome::complete(['exportedAt' => date(DATE_ATOM)]);
        // or: ExternalWorkerOutcome::bpmnError('INVOICE_REJECTED')  -> modelled error path
        // or: ExternalWorkerOutcome::fail(retries: 2)               -> engine retry and backoff
        // throwing is reported as fail() with the exception message
    }
}
```

`ExternalWorkerJob` carries `id`, `topic`, `processInstanceId`, `executionId`, `elementId`, `elementName`, `retries`, the `variables` as a name-to-value map and the engine's `raw` payload.

## Running the poll loop

```bash
bin/console flowable:external-worker:run --topic=invoice-export --worker-id=worker-1
```

| Option | Default | Meaning |
|---|---|---|
| `--topic`, `-t` | every topic with a registered handler | topic to poll; repeatable |
| `--worker-id` | `<hostname>-<pid>` | worker identity used for the locks |
| `--lock-duration` | `PT10M` | ISO-8601 lock duration per acquired job |
| `--batch`, `-b` | `1` | jobs to acquire per topic and iteration |
| `--max-jobs` | none | stop after this many jobs |
| `--time-limit` | none | stop after this many seconds |
| `--once` | | run a single iteration over all topics, then exit |
| `--sleep` | `5` | seconds to wait after an iteration that found no work |
| `--api-configuration`, `-c` | the only active one | engine connection, see [configuration.md](configuration.md#selecting-a-configuration) |

Three rules the runner enforces, all deliberate:

- A **handler that throws becomes a `fail`**: the engine owns backoff and dead-lettering, the worker adds no second retry policy.
- A **topic without a handler is `unacquire`d, never failed**, because failing would spend a retry over an incomplete deployment.
- A **topic claimed by two handlers stops the worker at its start**, before the first acquire, with a `LogicException` (exit code 1 through the command). This applies to every registered topic, also one that was not requested with `--topic`, and also with `--once`, `--max-jobs` or `--time-limit`.

`lockDuration` and `retryTimeout` are **ISO-8601 durations** (`PT10M`), not numbers. A job which exhausted its retries disappears from `GET /external_worker_jobs` and is then only visible as `GET /jobs?kind=deadletter`, which is why the read-only `FlowJob` resource ships with this feature.

## Graceful shutdown needs ext-pcntl

With `ext-pcntl` loaded, SIGTERM and SIGINT finish the current job, unacquire whatever is still locked and exit, so a container restart leaves no jobs locked. With `--batch` greater than 1, the rest of the acquired batch is unacquired on a stop instead of being processed.

Without pcntl the command still runs (`getSubscribedSignals()` returns an empty list, so Symfony does not refuse to start it), but nothing handles the signal: on SIGTERM the acquired jobs stay locked until their `lockDuration` expires, and the engine hands them out again only after that. Install pcntl before running this as a long-lived worker process, and keep `--lock-duration` short enough that a lost lock is not painful.

## Single job commands and HTTP operations

The job commands `flowable:external-worker:complete`, `:fail`, `:bpmn-error` and `:unacquire` and the HTTP operations under `/external_worker_jobs` report one job by hand, for example from another process or for debugging. They need the `--worker-id` (or `workerId` in the body) that acquired the job; the audit records the worker id as actor. See [console-commands.md](console-commands.md#external-worker) and [resources.md](resources.md).

See also: [console-commands.md](console-commands.md), [errors-and-audit.md](errors-and-audit.md), [permissions.md](permissions.md)
