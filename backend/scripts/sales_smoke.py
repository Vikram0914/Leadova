"""Local API smoke test. Requires a disposable sales-test@example.invalid admin."""
import requests
from urllib.parse import unquote
from uuid import uuid4

base = "http://localhost:8000"
s = requests.Session()
s.headers.update({"Origin": "http://localhost:3000", "Accept": "application/json"})
s.get(base + "/sanctum/csrf-cookie").raise_for_status()
s.headers["X-XSRF-TOKEN"] = unquote(s.cookies.get("XSRF-TOKEN"))

def call(method, path, data=None, expected=200):
    s.headers["X-XSRF-TOKEN"] = unquote(s.cookies.get("XSRF-TOKEN"))
    r = s.request(method, base + "/api/v1" + path, json=data)
    assert r.status_code == expected, (path, r.status_code, r.text[:500])
    return r.json()

call("POST", "/auth/login", {"email": "sales-test@example.invalid", "password": "CorrectPassword123!"})
suffix = uuid4().hex[:6]
b = call("POST", "/businesses", {"name": "Smoke Bakery " + suffix, "industry": "Bakery", "area": "Adyar", "city": "Chennai"}, 201)["data"]
bid = b["id"]
assert call("GET", "/businesses")["meta"]["total"] >= 1
call("POST", f"/businesses/{bid}/contacts", {"channel": "email", "value": "hello@example.invalid"}, 201)
o = call("POST", "/opportunities", {"business_id": bid, "service": "seo"}, 201)["data"]
oid = o["id"]
call("PATCH", f"/opportunities/{oid}", {"status": "contacted"})
f = call("POST", "/follow-ups", {"business_id": bid, "opportunity_id": oid, "owner_id": 1, "title": "Call bakery", "due_at": "2027-01-10T10:00:00Z"}, 201)["data"]
call("POST", f"/follow-ups/{f['id']}/complete")
call("POST", f"/follow-ups/{f['id']}/reopen")
call("POST", "/activities", {"business_id": bid, "opportunity_id": oid, "kind": "call", "summary": "Discussed SEO"}, 201)
d = call("POST", "/outreach-drafts", {"opportunity_id": oid, "channel": "email", "body": "Hello Smoke Bakery, would you like to discuss SEO?"}, 201)["data"]
call("PATCH", f"/outreach-drafts/{d['id']}/approval", {"approval_status": "approved"})
blocked = call("POST", "/outreach-drafts", {"opportunity_id": oid, "channel": "whatsapp", "body": "Would you like to discuss SEO?"}, 201)["data"]
call("POST", "/suppression-records", {"business_id": bid, "channel": "whatsapp", "value": suffix, "reason": "Opted out"}, 201)
call("PATCH", f"/outreach-drafts/{blocked['id']}/approval", {"approval_status": "approved"}, 409)
assert call("GET", f"/businesses/{bid}")["data"]["contacts"]
assert call("GET", f"/activities?business_id={bid}")["meta"]["total"] >= 6
imported = call("POST", "/business-imports", {"provider": "manual-review", "external_id": suffix, "retrieved_at": "2026-12-20T00:00:00Z", "name": b["name"], "industry": "Bakery", "area": "Adyar", "city": "Chennai", "contacts": [{"channel": "phone", "value": "9999999999"}]}, 201)["data"]
assert imported["status"] == "review_required"
reviews = call("GET", "/merge-reviews")["data"]
review = next(item for item in reviews if item["candidate_business_id"] == imported["business_id"])
call("PATCH", f"/merge-reviews/{review['id']}", {"decision": "merged"})
assert len(call("GET", f"/businesses/{bid}")["data"]["contacts"]) >= 2
assert call("GET", "/audits")["meta"]["total"] == 0
assert call("GET", "/reports")["meta"]["total"] == 0
staff_email = f"staff-{suffix}@example.invalid"
call("POST", "/users", {"name": "Smoke Staff", "email": staff_email, "mobile": "9876543210", "role": "staff", "status": "active", "password": "CorrectPassword123!", "password_confirmation": "CorrectPassword123!"}, 201)
staff = requests.Session()
staff.headers.update({"Origin": "http://localhost:3000", "Accept": "application/json"})
staff.get(base + "/sanctum/csrf-cookie").raise_for_status()
staff.headers["X-XSRF-TOKEN"] = unquote(staff.cookies.get("XSRF-TOKEN"))
assert staff.post(base + "/api/v1/auth/login", json={"email": staff_email, "password": "CorrectPassword123!"}).status_code == 200
assert staff.get(base + f"/api/v1/businesses/{bid}").json()["data"]["id"] == bid
assert staff.get(base + f"/api/v1/opportunities/{oid}").json()["data"]["status"] == "contacted"
assert staff.get(base + "/api/v1/users").status_code == 403
print("Sales API smoke passed", bid, oid)
