"""Disposable local operations integration test; requires operations-test admin."""
import requests
from urllib.parse import unquote
from datetime import datetime, timezone, timedelta

base = "http://localhost:8000"
admin = requests.Session()
admin.headers.update({"Origin": "http://localhost:3000", "Accept": "application/json"})
admin.get(base + "/sanctum/csrf-cookie").raise_for_status()

def call(session, method, path, data=None, expected=200):
    session.headers["X-XSRF-TOKEN"] = unquote(session.cookies.get("XSRF-TOKEN"))
    r = session.request(method, base + "/api/v1" + path, json=data)
    assert r.status_code == expected, (path, r.status_code, r.text[:700])
    return r.json()

call(admin, "POST", "/auth/login", {"email": "operations-test@example.invalid", "password": "CorrectPassword123!"})
staff = call(admin, "POST", "/users", {"name": "Operations Staff", "email": "operations-staff@example.invalid", "mobile": "9876543210", "role": "staff", "status": "active", "password": "CorrectPassword123!", "password_confirmation": "CorrectPassword123!"}, 201)["data"]
sid = staff["id"]
business = call(admin, "POST", "/businesses", {"name": "Operations Bakery", "industry": "Bakery", "area": "Adyar", "city": "Chennai"}, 201)["data"]
bid = business["id"]
opp = call(admin, "POST", "/opportunities", {"business_id": bid, "service": "seo"}, 201)["data"]
oid = opp["id"]
rule = call(admin, "POST", "/automation/rules", {"name": "Assignment alert", "trigger_key": "opportunity_assigned", "action_key": "notify_admins", "configuration": {"service": "seo"}}, 201)["data"]
call(admin, "PATCH", f"/opportunities/{oid}", {"owner_id": sid})
due = (datetime.now(timezone.utc) - timedelta(days=1)).isoformat()
follow = call(admin, "POST", "/follow-ups", {"business_id": bid, "owner_id": sid, "title": "Call bakery", "due_at": due}, 201)["data"]
assert call(admin, "GET", "/dashboard")["data"]["kpis"]["businesses"] == 1
assert call(admin, "GET", "/dashboard")["data"]["kpis"]["overdueFollowUps"] == 1
assert call(admin, "GET", "/automation/executions")["meta"]["total"] == 1
assert call(admin, "GET", "/usage")["data"]["estimated_spend"] == 0
assert call(admin, "GET", "/admin/audit-logs")["meta"]["total"] >= 2
assert call(admin, "GET", "/integrations/geoapify/status")["data"]["configured"] is False

worker = requests.Session()
worker.headers.update({"Origin": "http://localhost:3000", "Accept": "application/json"})
worker.get(base + "/sanctum/csrf-cookie").raise_for_status()
call(worker, "POST", "/auth/login", {"email": "operations-staff@example.invalid", "password": "CorrectPassword123!"})
assert call(worker, "GET", "/notifications")["unread_count"] >= 2
assert call(worker, "GET", "/usage", expected=403)["error"]["code"] == "FORBIDDEN"
print("Operations API smoke passed", rule["id"], follow["id"])
