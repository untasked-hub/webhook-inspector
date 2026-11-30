A captured event can stop at the receiver by design. A matching event can also reach the destination and fail there. Start with three requests that change one input at a time, then add a fourth request to make the destination fail on purpose. You will have a known example of both kinds of outcome.

![A POST with sandbox data is forwarded. A PUT or a different environment is captured without a delivery attempt.](/blog/testing-conditional-webhook-forwarding.svg)

## 1. Define a three-request matrix

Use a receiver dedicated to sandbox traffic. In Webhook Inspector, enable forwarding on your test destination and configure method `POST`, JSON path `data.environment`, and JSON value `sandbox`. The path starts at the root of the payload. The configured value is a string and both conditions must match. Keep the rest of the envelope constant and give each request its own ID. This lets you match capture rows, delivery attempts, and destination logs even when several requests arrive in the same second.

Start with `evt_route_001`, a `POST` with `sandbox`. It should produce a capture and a delivery attempt. For `evt_route_002`, change only the method to `PUT`. For `evt_route_003`, restore `POST` and change only the environment to `production`. Both should be captured and neither should create a delivery attempt. The word `production` here is just a synthetic field value.

## 2. Run the matrix locally

Save the following as `routes.py` and run `python3 routes.py`. It uses standard-library Python to simulate the routing decision in process and call an actual local HTTP destination. The fourth case uses the passing inputs again, with an event ID that makes the local destination return `503`. The script uses a loopback address and an automatically assigned port.

```python
import json
from http.client import HTTPConnection
from http.server import BaseHTTPRequestHandler, HTTPServer
from threading import Thread


class Destination(BaseHTTPRequestHandler):
    def do_POST(self):
        raw = self.rfile.read(int(self.headers["Content-Length"]))
        event = json.loads(raw)
        status = 503 if event["id"] == "evt_route_004" else 204
        self.send_response(status)
        self.end_headers()

    def log_message(self, *args):
        pass


cases = [
    ("evt_route_001", "POST", "sandbox", 204),
    ("evt_route_002", "PUT", "sandbox", None),
    ("evt_route_003", "POST", "production", None),
    ("evt_route_004", "POST", "sandbox", 503),
]

with HTTPServer(("127.0.0.1", 0), Destination) as server:
    worker = Thread(target=server.serve_forever)
    worker.start()
    try:
        for event_id, method, environment, expected in cases:
            raw = json.dumps({
                "id": event_id, "data": {"environment": environment},
            }).encode()
            print(f"{event_id}: captured")
            event = json.loads(raw)
            status = None
            if method == "POST" and event["data"]["environment"] == "sandbox":
                conn = HTTPConnection("127.0.0.1", server.server_port, timeout=5)
                try:
                    conn.request(method, "/sink", raw,
                                 {"Content-Type": "application/json"})
                    response = conn.getresponse()
                    response.read()
                    status = response.status
                finally:
                    conn.close()
            print(f"  delivery: {status if status is not None else 'skipped'}")
            assert status == expected
    finally:
        server.shutdown()
        worker.join()
```

Expect four capture lines. The delivery lines should be `204`, `skipped`, `skipped`, and `503` in order. If both negative cases somehow attempt forwarding in your integration, check whether the rule is attached to the destination you are observing. If only one negative case fails, use that row to narrow the field to inspect. Remember that the destination error case matches the rules. Its HTTP status is available precisely because the router tried to deliver it.

## Verify the destination separately

### 3. Compare the capture with the attempt

Repeat the matrix in your sandbox setup with a controlled HTTPS test destination reachable from the inspector. Keep the script’s loopback destination local. First verify all three IDs in capture history, then compare the destination’s delivery history for those same captures. When a matching capture has no attempt, check whether automatic forwarding is enabled and whether the method and decoded JSON value match the saved filter exactly. Check the raw envelope if you suspect a missing path or malformed JSON.

When an attempt exists, read its response or transport error and look for the event ID in the destination log. An HTTP `503` means an HTTP service answered. A connection or TLS error can occur before the application sees any bytes. If the destination retries or processes asynchronously, count the initial attempt and record subsequent work separately. Retain the event ID and observed result for each row so that a future rule edit can be checked against the same matrix.

Once the baseline behaves as expected, substitute a payload with no `environment` key and confirm it is skipped. Then try `"Sandbox"` with a capital letter. Exact matching makes that a separate value. These are useful regression cases if another component starts normalizing payload values before it hands them to the router.
