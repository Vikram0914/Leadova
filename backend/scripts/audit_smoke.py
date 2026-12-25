"""Local audit API smoke; requires disposable audit-test@example.invalid admin and business 1."""
import requests
import sys
from urllib.parse import unquote

base = "http://localhost:8000"
s = requests.Session()
s.headers.update({"Origin": "http://localhost:3000", "Accept": "application/json"})
s.get(base + "/sanctum/csrf-cookie").raise_for_status()

def call(method, path, data=None, expected=200):
    s.headers["X-XSRF-TOKEN"] = unquote(s.cookies.get("XSRF-TOKEN"))
    r = s.request(method, base + "/api/v1" + path, json=data)
    assert r.status_code == expected, (path, r.status_code, r.text[:600])
    return r.json()

call("POST", "/auth/login", {"email": "audit-test@example.invalid", "password": "CorrectPassword123!"})
if "--verify" in sys.argv:
    seo_report = call("GET", "/audits/2")["data"]
    assert seo_report["status"] == "complete"
    assert seo_report["findings"]
    ads_report = call("GET", "/audits/3")["data"]
    assert ads_report["status"] == "partial"
    assert ads_report["findings"][0]["evidence"][0]["state"] == "unable-to-verify"
    opportunity = call("GET", "/opportunities")["data"][0]
    assert opportunity["score"] is not None
    detail = call("GET", f"/opportunities/{opportunity['id']}")["data"]
    assert detail["score_history"][0]["rule_version"] == 1
    finding_id = seo_report["findings"][0]["id"]
    call("PATCH", f"/findings/{finding_id}/review", {"review_state": "rejected", "note": "Human review found this check irrelevant."})
    assert call("GET", f"/opportunities/{opportunity['id']}")["data"]["score"] <= opportunity["score"]
    assert call("POST", "/audits/2/rerun", expected=202)["data"]["status"] == "queued"
    print("Audit report, scoring, review, and rerun passed")
    sys.exit()
website = call("POST", "/businesses/1/audits", {"service": "website"}, 202)["data"]
assert call("POST", "/businesses/1/audits", {"service": "website"}, 409)["error"]["code"] == "AUDIT_IN_PROGRESS"
seo = call("POST", "/businesses/1/audits", {"service": "seo"}, 202)["data"]
ads = call("POST", "/businesses/1/audits", {"service": "google-ads"}, 202)["data"]
print(website["id"], seo["id"], ads["id"])
