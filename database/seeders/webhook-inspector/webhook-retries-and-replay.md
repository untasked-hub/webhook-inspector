Your handler commits a change, but the sender receives an error. On the next attempt, the same event reaches your code again. Can the handler acknowledge it without doing the work twice? Use one synthetic event and a transaction to make the answer observable.

![The first attempt commits a receipt and marker before returning 503. The repeat returns 204 and leaves one marker.](/blog/webhook-retries-and-replay.svg)

## Make one event safe to deliver twice

### 1. Pick a key that survives redelivery

Use the stable event identifier from the sender’s contract and scope it to the verified sender and account. In this exercise, `evt_retry_001` belongs to `demo-sender` and `demo-account`. A new transport attempt could carry a different request ID or signature timestamp. The event identity should survive those changes. If you share a consumer across tenants, confirm with two synthetic tenants that equal event IDs remain independent.

Put a uniqueness constraint on the scoped key. Write the receipt and the local business change within the same transaction. Here the business change is a harmless marker. If you need to call another system, write an outbox entry in that transaction and give the downstream operation a stable idempotency key wherever its API supports one. A repeat after an ambiguous timeout is safer when the downstream system can identify the original operation.

## Exercise the acknowledgment failure

### 2. Commit the work and then simulate a failed response

Save this as `retry.py` and run `python3 retry.py`. The script uses only Python’s standard library and a temporary SQLite database. It simulates handler calls and reports the HTTP statuses a wrapper would return. Each invocation opens its own connection, including the two concurrent deliveries. Authentication would run before this function in a real consumer.

```python
import sqlite3
from concurrent.futures import ThreadPoolExecutor
from contextlib import closing
from pathlib import Path
from tempfile import TemporaryDirectory


def deliver(path, event, lose_ack=False):
    key = ("demo-sender", "demo-account", event["id"])
    with closing(sqlite3.connect(path, timeout=5)) as db, db:
        receipt = db.execute(
            "INSERT INTO receipts VALUES (?, ?, ?) "
            "ON CONFLICT(sender, account, event_id) DO NOTHING", key
        )
        if receipt.rowcount == 1:
            db.execute("INSERT INTO markers VALUES (?, ?, ?)", key)
    return 503 if lose_ack else 204


with TemporaryDirectory() as tmp:
    path = Path(tmp) / "retry.sqlite"
    with closing(sqlite3.connect(path)) as db, db:
        db.executescript("""
            CREATE TABLE receipts (
                sender TEXT NOT NULL, account TEXT NOT NULL,
                event_id TEXT NOT NULL, PRIMARY KEY (sender, account, event_id)
            );
            CREATE TABLE markers (sender TEXT, account TEXT, event_id TEXT);
        """)
    first = {"id": "evt_retry_001", "type": "demo.marker"}
    second = {"id": "evt_retry_002", "type": "demo.marker"}
    statuses = [deliver(path, first, lose_ack=True), deliver(path, first)]
    with ThreadPoolExecutor(max_workers=2) as pool:
        statuses.extend(pool.map(lambda event: deliver(path, event),
                                 [second, second]))
    with closing(sqlite3.connect(path)) as db:
        counts = db.execute(
            "SELECT event_id, COUNT(*) FROM markers GROUP BY event_id "
            "ORDER BY event_id"
        ).fetchall()
    print("responses:", statuses)
    print("markers:", counts)
    assert statuses == [503, 204, 204, 204]
    assert counts == [("evt_retry_001", 1), ("evt_retry_002", 1)]
```

Expect `[503, 204, 204, 204]` and one marker per event. The first delivery commits before returning `503`. Its retry finds the existing receipt and acknowledges successfully. Either of the two deliveries of the second event can win the insert, and the uniqueness constraint limits the marker count to one. The two event IDs prove that the handler still accepts independent work. To exercise the rollback side, temporarily raise an exception immediately after inserting the receipt. Catch the exception in the driver, then check that a later healthy delivery can still insert its receipt and marker.

### 3. Compare a provider retry with a manual replay

In a test receiver, pick one captured request and send it to a test handler that implements the same transaction. Configure the first attempt to fail only after commit. If the sandbox sender supports retries, let it send again and record both attempt results. Then use replay against your test destination and look up the same scoped event key. It should still have only one marker. A replay can use different timing or headers from the provider retry, so capture which path you exercised in your test record.

If replay fails signature validation because the timestamp expired, generate a newly signed synthetic request for your local handler while keeping the event ID stable. If a duplicate returns a database error, inspect how the consumer handles its unique-key conflict. If it returns success but writes two markers, inspect which operation is outside the transaction. Those checks distinguish delivery behavior from the state your consumer leaves behind.

Check how long the receipt remains available relative to the sender’s retry window and your replay policy. A successful duplicate test today tells you little about a replay made after the receipt has expired. Include an older synthetic fixture in the test plan if operators can replay events after the normal retry window.
