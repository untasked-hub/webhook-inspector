Two JSON documents can parse to the same object and still produce different webhook signatures. If verification fails after a proxy or middleware change, test the bytes you received before changing keys. One small fixture can tell you whether the failure comes from the body, signing key, or timestamp.

![The original request bytes and timestamp feed an HMAC check, followed by a separate freshness check.](/blog/verifying-webhook-signatures-hmac-sha256.svg)

## Verify the bytes your server received

### 1. Write down the signing contract

This Python 3 exercise uses a local teaching scheme. The sender computes HMAC-SHA256 over the decimal timestamp, a literal period, and the original body bytes. It sends the timestamp separately and encodes the digest as 64 lowercase hexadecimal characters. The verifier accepts timestamps within 300 seconds of its clock. Match your actual sender’s separators, header syntax, encoding, and clock rules when implementing its contract.

At the receiving edge, save the body as bytes before handing it to a JSON parser. Keep the timestamp text from the header for reconstructing the signed message. Parsing JSON and serializing the object again can change spacing, escaping, key order, or a trailing newline. A signature commits to the original bytes. Use a local key for this fixture and keep the verifier’s clock fixed so the results are repeatable.

### 2. Prove the baseline and isolate four failures

Save this as `verify.py` and run `python3 verify.py`. It needs no server or dependencies. Each failure modifies one part of the accepted case. The stale case is signed again with its own timestamp so it reaches the freshness check with a valid digest.

```python
import hashlib
import hmac
import json
import re

key = b"local-demo-key"
now = 1_800_000_000
timestamp = str(now)
body = b'{"id":"evt_sig_001", "type":"demo.ping"}'


def sign(secret, stamp, raw):
    message = stamp.encode("ascii") + b"." + raw
    return hmac.new(secret, message, hashlib.sha256).hexdigest()


def verify(stamp, raw, supplied):
    if not re.fullmatch(r"[0-9]{1,12}", stamp):
        return "malformed timestamp"
    if not re.fullmatch(r"[0-9a-f]{64}", supplied):
        return "malformed digest"
    expected = sign(key, stamp, raw)
    if not hmac.compare_digest(expected, supplied):
        return "digest mismatch"
    if abs(now - int(stamp)) > 300:
        return "outside time window"
    return "accepted"


digest = sign(key, timestamp, body)
rewritten = json.dumps(json.loads(body)).encode("utf-8")
stale = str(now - 301)
cases = [
    ("original", timestamp, body, digest, "accepted"),
    ("rewritten", timestamp, rewritten, digest, "digest mismatch"),
    ("wrong key", timestamp, body,
     sign(b"other-demo-key", timestamp, body), "digest mismatch"),
    ("stale", stale, body, sign(key, stale, body), "outside time window"),
    ("bad encoding", timestamp, body, "xyz", "malformed digest"),
]

for label, stamp, raw, supplied, expected in cases:
    result = verify(stamp, raw, supplied)
    print(f"{label}: {result}")
    assert result == expected
```

The first line should read `original: accepted`. The rewritten body and wrong key both report `digest mismatch`. The timestamped fixture reports `outside time window`, and the final case reports `malformed digest`. Try changing the stale offset to exactly 300 seconds. This example accepts both boundaries of the window, so update that case’s expected result to `accepted`. Use the same technique to test a future timestamp. Keep separate checks for time and digest so a clock failure can be reproduced without guessing which bytes were signed.

### 3. Compare the two sides of forwarding

Once the direct test passes, repeat it through your sandbox middleware and forwarder. For this synthetic fixture, compare the byte count and a SHA-256 fingerprint of the raw body at each hop. The fingerprint isolates rewriting in transit. Verify that the signature-related headers reached the destination and that the destination validates the original timestamp text. If the body fingerprints match, check the key associated with the destination endpoint, then check the expected message construction and how the digest was decoded. If you intentionally transform a payload, give the transformed request its own signing contract with the downstream handler.

For rotation, add fixtures for the current and incoming test keys, with an explicit overlap interval. During the overlap, verify both fixtures under the same message and freshness rules. After retiring the old key, rerun both and expect only the incoming key’s fixture to pass. Log the verification outcome and a correlation ID. Keep signing material and full signatures out of troubleshooting logs. Freshness limits how long a captured request can be reused. A consumer that changes state also needs to recognize a repeated event within that window.

Keep the raw fixture in binary form when moving the test into an HTTP suite. Command-line tools and editors can append a newline or normalize line endings when they read text. Check the length before sending and confirm that the verifier receives that length. Then add a dedicated case that appends a newline and expects rejection.
