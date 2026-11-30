The sender says “delivered,” but your handler never logs the event. Start by asking which URL returned that response. A capture endpoint can acknowledge the sender while its subsequent attempt to reach your handler fails. A timeline for one event turns those two outcomes into separate pieces of evidence.

![A sender receives HTTP 202 from capture, while the handler returns HTTP 415 to the forwarding attempt.](/blog/debugging-webhook-captures.svg)

## Build a capture timeline

### 1. Give the event a stable label

Pick one synthetic event, such as `evt_capture_001`. In a sandbox investigation, record the event ID, attempt time in UTC, HTTP method, and destination from the sender’s delivery log. Keep private receiver URLs out of shared reports. If the sender made several attempts, record the attempt numbers alongside the event ID so you can tell which response belongs to which request. This distinction matters when the sender retries automatically and your capture list contains several nearly identical rows.

If there is no delivery attempt at all, confirm the subscription includes the event type and belongs to the environment that emitted it. If there is an attempt but no matching capture, compare the exact destination, including its path, and check the response or network error in the sender’s log. Make one change at a time and rerun the same fixture so you can tell whether it helped.

### 2. Reproduce an acknowledgment followed by a parser failure

Save this Python 3 script as `capture.py` and run `python3 capture.py`. It starts two temporary loopback endpoints on a single local server and sends one synthetic request. The capture endpoint acknowledges and retains the raw body. The driver then simulates forwarding those same bytes to the handler after the acknowledgment. The script exits after printing the timeline.

```python
from http.client import HTTPConnection
from http.server import BaseHTTPRequestHandler, HTTPServer
from threading import Thread
from urllib.parse import urlencode

event_id = "evt_capture_001"
captured = {}


class Handler(BaseHTTPRequestHandler):
    def do_POST(self):
        body = self.rfile.read(int(self.headers["Content-Length"]))
        kind = self.headers["Content-Type"]
        if self.path == "/capture":
            captured.update(body=body, kind=kind)
            status = 202
        elif self.path == "/handler":
            status = 204 if kind == "application/json" else 415
        else:
            status = 404
        self.send_response(status)
        self.end_headers()

    def log_message(self, *args):
        pass


with HTTPServer(("127.0.0.1", 0), Handler) as server:
    worker = Thread(target=server.serve_forever)
    worker.start()

    def send(path, body, kind):
        conn = HTTPConnection("127.0.0.1", server.server_port, timeout=5)
        try:
            conn.request("POST", path, body, {"Content-Type": kind})
            response = conn.getresponse()
            response.read()
            return response.status
        finally:
            conn.close()

    try:
        form = urlencode({"payload": '{"id":"evt_capture_001"}'})
        ack = send("/capture", form, "application/x-www-form-urlencoded")
        delivery = send("/handler", captured["body"], captured["kind"])
        print(f"{event_id} sender -> capture: {ack}")
        print(f"{event_id} capture -> handler: {delivery}")
        assert (ack, delivery) == (202, 415)
    finally:
        server.shutdown()
        worker.join()
```

Expect `sender -> capture: 202` and `capture -> handler: 415` on separate lines. The status pair is intentional. In this fixture, the handler supports JSON and rejects a form-encoded envelope. To check your diagnosis, change the sender to pass the JSON string `'{"id":"evt_capture_001"}'` with content type `application/json` and change the expected pair to `(202, 204)`. Change the bytes and the header together. Changing only the header would fool this toy handler’s media-type check, while a real JSON parser would still see an invalid body.

### 3. Read the same timeline in Webhook Inspector

Find the sandbox request in the receiver’s capture history and compare the method, content type, and payload with your sender record. Search for the event identifier inside the envelope you actually received. If the capture exists but your handler has no trace, check the configured forwarding destination and conditions. With forwarding enabled, look for the matching outbound attempt and its recorded outcome. A downstream `415` gives you a specific handler contract to check. If the outbound attempt reports a transport error, start with the destination URL, reachability, and TLS. If the handler acknowledged the request and queues work, use its logs or job outcome to trace processing after that response.

### 4. Keep the smallest fixture that explains the failure

Record the event ID, capture result, forwarding result, and the envelope that reproduced the problem. Rebuild the fixture with synthetic identifiers before sharing it. If signatures are involved, sign the resulting fixture with a local test key. Keep one assertion for the failure you observed and another for the corrected request. When a subscription or parser changes later, those assertions tell you whether the handler still supports the format your sender uses.

When the handler runs behind another proxy, confirm which component emitted the response. Compare the time of the outbound attempt with the handler’s access log and parser log. A proxy access entry with no parser entry narrows the problem to the part of the stack that runs before the handler.
