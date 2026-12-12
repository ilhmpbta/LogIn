#!/usr/bin/env python3
"""Generate simulated security telemetry for the LacakWaskitha ingestion API."""

import argparse
import json
import os
import random
import sys
import time
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import datetime, timezone

try:
    import requests
except ImportError:
    print("Install the requests package first: pip install requests", file=sys.stderr)
    sys.exit(1)

SERVER_GEO = [
    "auth-srv-01",
    "auth-srv-02",
    "web-api-01",
    "web-api-02",
    "db-master-01",
    "db-replica-01",
    "sys-core-01",
    "edge-fw-01",
]

SOURCE_GEO = [
    "192.168.1.105",
    "185.220.101.5",
    "45.33.32.156",
    "103.152.36.99",
    "23.129.64.131",
]

SCENARIOS = ("ssh-brute", "sqli", "scan", "mixed")


def generate_payload(scenario, override_ip=None, override_server=None):
    ip = override_ip or random.choice(SOURCE_GEO)
    now = datetime.now(timezone.utc)

    if scenario == "ssh-brute":
        host = override_server or random.choice(["auth-srv-01", "auth-srv-02"])
        source = "auth.log"
        process_id = random.randint(10000, 65000)
        port = random.randint(30000, 65000)
        timestamp = now.strftime("%b %d %H:%M:%S")
        payload = f"{timestamp} {host} sshd[{process_id}]: Failed password for root from {ip} port {port} ssh2"
    elif scenario == "sqli":
        host = override_server or "web-api-01"
        source = "nginx.access.log"
        timestamp = now.strftime("%d/%b/%Y:%H:%M:%S")
        payload = (
            f"{ip} - - [{timestamp} +0000] "
            '"GET /api/v1/users?id=1%27%20OR%20%271%27=%271 HTTP/1.1" '
            '500 512 "-" "sqlmap/1.5"'
        )
    elif scenario == "scan":
        host = override_server or "edge-fw-01"
        source = "kern.log"
        timestamp = now.strftime("%b %d %H:%M:%S")
        seconds = random.randint(10000, 99999)
        fraction = random.randint(100, 999)
        source_port = random.randint(30000, 65000)
        payload = (
            f"{timestamp} {host} kernel: [{seconds}.{fraction}] "
            f"[UFW BLOCK] IN=eth0 SRC={ip} DST=10.0.0.1 PROTO=TCP SPT={source_port} DPT=22"
        )
    else:
        raise ValueError(f"Unknown scenario: {scenario}")

    return {"host": host, "source": source, "payload": payload}


def validation_error(item):
    if not isinstance(item, dict):
        return "event must be an object"

    for key in ("host", "source", "payload"):
        value = item.get(key)
        if not isinstance(value, str) or not value.strip():
            return f"{key} must be a non-empty string"
        if any(ord(character) < 32 or ord(character) >= 127 for character in value):
            return f"{key} contains non-printable or non-ASCII characters"

    return None


def post_event(base_url, token, event, timeout=10):
    url = f"{base_url.rstrip('/')}/api/telemetry/logs"
    headers = {
        "X-Agent-Token": token,
        "Content-Type": "application/json",
        "Accept": "application/json",
    }
    started_at = time.time()

    try:
        response = requests.post(url, json=event, headers=headers, timeout=timeout)
        return response.status_code, response.text, time.time() - started_at
    except requests.exceptions.Timeout:
        return 408, "Timeout", time.time() - started_at
    except requests.exceptions.RequestException as exception:
        return 599, str(exception), time.time() - started_at


def handle_error(status, body, base_url):
    if status == 401:
        print("ERROR 401: Unauthorized — check APP_AGENT_SECRET.", file=sys.stderr)
    elif status == 404:
        print(f"ERROR 404: {base_url.rstrip('/')}/api/telemetry/logs was not found.", file=sys.stderr)
    elif status == 422:
        print(f"ERROR 422: Validation failed: {body}", file=sys.stderr)
    elif status in (408, 599):
        print(f"ERROR: request to {base_url} timed out or failed before receiving a response.", file=sys.stderr)
    elif status >= 500:
        print(f"ERROR {status}: the application returned a server error. Check storage/logs/laravel.log.", file=sys.stderr)
    else:
        print(f"ERROR {status}: {body}", file=sys.stderr)


def main():
    parser = argparse.ArgumentParser(description="Generate simulated LacakWaskitha security telemetry.")
    parser.add_argument("--base-url", default=os.getenv("APP_URL", "http://localhost:8000"))
    parser.add_argument("--token", default=os.getenv("APP_AGENT_SECRET"))
    parser.add_argument("--scenario", choices=SCENARIOS, default="ssh-brute")
    parser.add_argument("--count", type=int, help="Number of logs to send")
    parser.add_argument("--delay", type=float, default=0.3)
    parser.add_argument("--concurrent", type=int, default=1)
    parser.add_argument("--source-ip", default=None)
    parser.add_argument("--server", default=None)
    parser.add_argument("--dry-run", action="store_true")
    parser.add_argument("--validate", action="store_true")
    parser.add_argument("--quiet", action="store_true")

    args = parser.parse_args()

    if args.count is None:
        args.count = {
            "ssh-brute": 5,
            "sqli": 2,
            "scan": 50,
            "mixed": 20,
        }[args.scenario]

    if args.count < 1:
        parser.error("--count must be at least 1")
    if args.delay < 0:
        parser.error("--delay must be zero or greater")
    if args.concurrent < 1:
        parser.error("--concurrent must be at least 1")

    scenario_names = ["ssh-brute", "sqli", "scan"]
    events = []
    for index in range(args.count):
        scenario = scenario_names[index % len(scenario_names)] if args.scenario == "mixed" else args.scenario
        events.append(generate_payload(scenario, args.source_ip, args.server))

    if args.validate:
        for event in events:
            error = validation_error(event)
            if error:
                print(f"Validation failed: {error}: {event}", file=sys.stderr)
                return 1
        print(f"Validation passed for {len(events)} event(s).")
        return 0

    if args.dry_run:
        for event in events:
            print(json.dumps(event, separators=(",", ":")))
        return 0

    if not args.token:
        print("APP_AGENT_SECRET is not set. Pass --token or add it to the environment.", file=sys.stderr)
        return 1

    success_count = 0
    failure_count = 0
    latencies = []

    def send(index, event):
        status, body, duration = post_event(args.base_url, args.token, event)
        return index, status, body, duration

    if args.concurrent > 1:
        with ThreadPoolExecutor(max_workers=args.concurrent) as executor:
            futures = [executor.submit(send, index, event) for index, event in enumerate(events)]
            for future in as_completed(futures):
                index, status, body, duration = future.result()
                latencies.append(duration)
                if 200 <= status < 300:
                    success_count += 1
                    if not args.quiet:
                        print(f"[{index + 1}/{args.count}] POST {events[index]['source']} from {events[index]['host']} -> {status}")
                else:
                    failure_count += 1
                    handle_error(status, body, args.base_url)
    else:
        for index, event in enumerate(events):
            _, status, body, duration = send(index, event)
            latencies.append(duration)
            if 200 <= status < 300:
                success_count += 1
                if not args.quiet:
                    print(f"[{index + 1}/{args.count}] POST {event['source']} from {event['host']} -> {status}")
            else:
                failure_count += 1
                handle_error(status, body, args.base_url)
            if args.delay > 0:
                time.sleep(args.delay)

    if not args.quiet:
        print(f"\nSent {args.count} log(s). {success_count} succeeded, {failure_count} failed.")
        if latencies:
            sorted_latencies = sorted(latencies)
            p50 = sorted_latencies[int(len(sorted_latencies) * 0.50)]
            p95_index = min(int(len(sorted_latencies) * 0.95), len(sorted_latencies) - 1)
            p95 = sorted_latencies[p95_index]
            print(f"Latency - p50: {p50:.3f}s, p95: {p95:.3f}s")
        print("Check the incident dashboard or incident list after the pipeline processes the logs.")

    return 0 if failure_count == 0 else 1


if __name__ == "__main__":
    sys.exit(main())
