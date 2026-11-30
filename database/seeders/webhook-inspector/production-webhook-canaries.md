A webhook endpoint can return success while its worker is stalled. A canary needs two observations you can correlate: the acknowledgment and the eventual work. Use a synthetic event whose only effect is a test marker, then check whether that marker arrives by a deadline.

![A synthetic event is acknowledged at ingress, then a worker writes a marker that the canary checks against a deadline.](/blog/production-webhook-canaries.svg)

## Choose a completion signal

### 1. Specify what passes before sending anything

Assign a unique correlation ID to each run. Record when you sent the event, when ingress acknowledged it, and when its marker appeared. A successful check requires an acknowledgment and exactly one marker for that ID by the completion deadline. Choose the deadline from your delivery objective and expected queue delay. Record whether you measured time to marker from submission or from acknowledgment so you can compare runs consistently.

The local exercise below uses a deadline measured from submission. In a deployed canary design, scope the event type and test identity to an isolated tenant. Decide where to read the marker and which logs can be searched by ID if a check fails. A marker can be as small as an event ID and completion time. Check once more after the processing or retry window if you need to detect duplicates that arrive later.

### 2. Rehearse three outcomes on your machine

Save this as `canary.py` and run `python3 canary.py`. The ingress function enqueues a synthetic event and returns `202`. A background thread represents queue processing. The harness exercises prompt completion, a worker that never starts, and a duplicate marker. It uses a monotonic clock for deadlines and a queue to observe markers.

```python
from queue import Empty, Queue
from threading import Thread
from time import monotonic
from uuid import uuid4


def ingress(jobs, event):
    jobs.put(event)
    return 202


def run(label, writes, expected):
    jobs, markers = Queue(), Queue()
    event = {"id": f"canary_{uuid4().hex}", "type": "demo.canary"}
    start = monotonic()
    deadline = start + 1.0
    ack = ingress(jobs, event)
    ack_ms = (monotonic() - start) * 1000

    def process():
        job = jobs.get()
        for _ in range(writes):
            markers.put((job["id"], monotonic()))

    worker = None
    if writes:
        worker = Thread(target=process)
        worker.start()

    observed = []
    while monotonic() < deadline:
        try:
            marker_id, completed_at = markers.get(
                timeout=max(0, deadline - monotonic())
            )
        except Empty:
            break
        if marker_id == event["id"] and completed_at <= deadline:
            observed.append(completed_at)
    if worker:
        worker.join()

    count = len(observed)
    print(f"{label}: {event['id']} HTTP {ack} in {ack_ms:.1f} ms,"
          f" markers={count}")
    if observed:
        print(f"  first marker: {(min(observed) - start) * 1000:.1f} ms")
    assert ack == 202 and count == expected


run("healthy", writes=1, expected=1)
run("worker absent", writes=0, expected=0)
run("duplicate effect", writes=2, expected=2)
```

All three runs acknowledge with `202`. Expect marker counts of `1`, `0`, and `2`. The script asserts the three observed outcomes so you can reproduce them. In a real check, the last two would alert. The harness waits the full deadline even after the first marker because a second marker can appear within the same interval. If a heavily loaded machine misses the healthy case’s deadline, raise the local budget and rerun. The one-second value is for this exercise.

### 3. Use the last observed hop to investigate

An absent acknowledgment sends you to sender and ingress logs. A fast acknowledgment with no marker sends you to queue admission, worker execution, and marker storage in that order. Search for the correlation ID at each hop and record the last place that saw it. A marker that appears after the deadline is evidence of completed work with excessive latency. Compare queue wait and processing time before deciding which component to investigate. Two markers for the same run point you toward retry handling or concurrency in the consumer.

For a release that changes routing, verification, or workers, compare the same measurements before and after the change. If you use a sandbox sender for the rehearsal, record that it exercises the sandbox path. A controlled sender can test the deployed ingress and worker when authorized, while a provider-generated test also exercises the provider’s delivery path. Keep canary events recognizable in logs and collect only the fields needed to explain the result.

Keep each run’s correlation ID in its alert so a responder can find its logs without searching every canary from the same time range. Store the observed marker count alongside the timings. That makes a duplicate distinguishable from a delay even when both cases got the same acknowledgment.
