"""HTTP tests for the Food Ordering System.

1. Import a fresh database.sql (without sample_data.php)
2. Start the app:  php -S localhost:8000   (inside the project folder)
3. Run:            python tests/test_app.py http://localhost:8000
Requires: pip install requests
"""
import datetime as dt
import re
import sys
import requests

BASE = sys.argv[1].rstrip("/") if len(sys.argv) > 1 else "http://localhost:8000"
TODAY = dt.date.today().strftime("%y%m%d")
passed = failed = 0


def check(name, ok):
    global passed, failed
    passed, failed = passed + bool(ok), failed + (not ok)
    print(("PASS " if ok else "FAIL ") + name)


def token(html):
    return re.search(r'name="csrf" value="(\w+)"', html).group(1)


def post(s, page, data, get_page=None):
    data = dict(data, csrf=token(s.get(BASE + "/" + (get_page or page)).text))
    return s.post(BASE + "/" + page, data=data)


def login(user, pw):
    s = requests.Session()
    r = post(s, "login.php", {"username": user, "password": pw})
    s.ok = "Logout" in r.text
    return s


def add(s, item_id, qty=1):
    return post(s, "index.php", {"item_id": item_id, "qty": qty}, get_page="index.php")


def checkout(s, **kw):
    d = {"customer_name": "Ana Cruz", "phone": "0917 555 0142", "order_type": "Pickup", "table_no": "", "address": "",
         "notes": "", "payment_method": "Cash", "payment_ref": ""}
    d.update(kw)
    return post(s, "checkout.php", d)


def order_id(staff, order_no):
    r = staff.get(BASE + "/orders.php", params={"q": order_no})
    m = re.search(r'order_view\.php\?id=(\d+)">' + re.escape(order_no), r.text)
    return int(m.group(1)) if m else None


def act(s, oid, **kw):
    return post(s, "action.php", dict(id=oid, **kw), get_page="index.php")  # any page with a form gives the session token


# --- customer menu and cart ---------------------------------------------
c = requests.Session()
r = c.get(BASE + "/index.php")
check("menu page loads with 18 dishes", r.status_code == 200 and r.text.count('class="dish"') == 18)
check("category filter shows only drinks", c.get(BASE + "/index.php?cat=5").text.count('class="dish"') == 4)
check("search finds sinigang", "Pork Sinigang" in c.get(BASE + "/index.php", params={"q": "sinigang"}).text)
r = add(c, 1, 2)
check("add to cart shows a message and cart count", "Added 2 x Chicken Adobo with Rice" in r.text and '<span class="count">2</span>' in r.text)
add(c, 1, 1)
add(c, 9, 1)
r = c.get(BASE + "/cart.php")
check("adding the same item again increases its quantity", 'name="qty[1]" value="3"' in r.text)
check("cart subtotal is correct (3 x 135 + 85 = 490)", "₱490.00" in r.text)
r = post(c, "cart.php", {"qty[1]": "2", "qty[9]": "0"})
check("updating quantities and removing with 0 works", 'name="qty[1]" value="2"' in r.text and "Lumpiang" not in r.text and "₱270.00" in r.text)
r = c.post(BASE + "/cart.php", data={"qty[1]": "5"})
check("cart update without a CSRF token is rejected", r.status_code == 400)
r = add(c, 999)
check("adding an unknown item is refused", "not available" in r.text)
r = add(c, 1, 500)
check("quantity is capped at 50", 'name="qty[1]" value="50"' in c.get(BASE + "/cart.php").text)
post(c, "cart.php", {"qty[1]": "2"})

# --- checkout validation ------------------------------------------------
r = checkout(c, customer_name="", phone="12345", order_type="Dine-in", table_no="")
check("checkout shows name, phone and table errors", all(t in r.text for t in ["Please enter your name.", "valid mobile number", "Choose a table number"]))
r = checkout(c, order_type="Delivery", address="Purok 4, Brgy. Bagong Silang")
check("delivery below the minimum order is rejected", "minimum order for delivery" in r.text)
r = checkout(c, payment_method="GCash", payment_ref="12")
check("GCash needs a reference number", "GCash reference number" in r.text)
r = checkout(c, customer_name="<script>alert(1)</script>", phone="")
check("form input is escaped when redisplayed", "<script>alert(1)</script>" not in r.text and "&lt;script&gt;" in r.text)

# --- place a pickup order -----------------------------------------------
r = checkout(c, notes="Extra rice please")
m = re.search(r"Your order (ORD-\d{6}-\d{3}) has been placed", r.text)
check("pickup order is placed and the customer lands on tracking", m is not None and "track.php" in r.url)
no1 = m.group(1) if m else ""
check("order number uses today's date and starts at 001", no1 == "ORD-%s-001" % TODAY)
check("tracking shows the order as received", "Order received" in r.text and 'class="now"' in r.text)
check("cart is empty after checkout", '<span class="count">0</span>' in r.text)
r = c.get(BASE + "/checkout.php")
check("checkout with an empty cart goes back to the menu", r.url.endswith("index.php"))
check("tracking with the wrong phone shows nothing", "could not find" in c.get(BASE + "/track.php", params={"no": no1, "phone": "09999999999"}).text)

# --- staff authentication and roles -------------------------------------
anon = requests.Session()
check("staff pages redirect to login", anon.get(BASE + "/dashboard.php").url.endswith("login.php"))
r = post(anon, "login.php", {"username": "cashier", "password": "wrong"})
check("wrong password is rejected", "Invalid username or password" in r.text)
cashier, kitchen, admin = login("cashier", "cashier123"), login("kitchen", "kitchen123"), login("admin", "admin123")
check("cashier, kitchen and admin can log in", cashier.ok and kitchen.ok and admin.ok)
check("kitchen staff land on the kitchen display", "Kitchen Display" in kitchen.get(BASE + "/login.php").text)
check("kitchen cannot open reports", kitchen.get(BASE + "/reports.php").status_code == 403)
check("cashier cannot open users", cashier.get(BASE + "/users.php").status_code == 403)

oid1 = order_id(cashier, no1)
check("cashier finds the order by number", oid1 is not None)
r = kitchen.get(BASE + "/kitchen.php")
check("kitchen display shows the order with its note", no1 in r.text and "Extra rice please" in r.text and "2x</b> Chicken Adobo" in r.text)

# --- workflow rules ------------------------------------------------------
r = act(cashier, oid1, status="Ready")
check("Pending cannot jump to Ready", "cannot be changed to Ready" in r.text)
r = act(kitchen, oid1, status="Cancelled", reason="no stock")
check("kitchen cannot cancel orders", "Kitchen staff can only" in r.text)
r = act(kitchen, oid1, status="Preparing", back="kitchen")
check("kitchen starts cooking", "Order marked as Preparing" in r.text)
r = act(kitchen, oid1, status="Ready", back="kitchen")
check("kitchen marks the order ready and it leaves the display", "Order marked as Ready" in r.text and no1 not in r.text)
r = act(cashier, oid1, status="Completed")
check("an unpaid order cannot be completed", "Mark the order as paid" in r.text)
r = act(kitchen, oid1, action="paid")
check("kitchen cannot record payments", "cannot record payments" in r.text)
r = act(cashier, oid1, action="paid")
check("cashier records the payment", "Payment recorded." in r.text and "Payment received (Cash)" in r.text)
r = act(cashier, oid1, action="paid")
check("payment cannot be recorded twice", "already paid" in r.text)
r = act(cashier, oid1, status="Completed")
check("paid order is completed", "Order marked as Completed" in r.text and "This order is closed." in r.text)
r = act(cashier, oid1, status="Preparing")
check("a completed order cannot be reopened", "cannot be changed" in r.text)
r = c.get(BASE + "/track.php", params={"no": no1, "phone": "+639175550142"})
check("customer tracking shows Completed (phone in +63 format works)", 'badge green">Completed' in r.text and r.text.count('class="done"') == 3)

# --- delivery order with GCash ------------------------------------------
add(c, 4, 2); add(c, 12, 1)
r = checkout(c, customer_name="Ben Aquino", phone="09181234567", order_type="Delivery", address="25 Mabini St., Brgy. San Roque",
             payment_method="GCash", payment_ref="1012 3456")
check("GCash reference with a space is rejected", "GCash reference number" in r.text)
r = checkout(c, customer_name="Ben Aquino", phone="09181234567", order_type="Delivery", address="25 Mabini St., Brgy. San Roque",
             payment_method="GCash", payment_ref="1012345678901")
m = re.search(r"Your order (ORD-\d{6}-\d{3})", r.text)
no2 = m.group(1) if m else ""
check("second order gets number 002", no2 == "ORD-%s-002" % TODAY)
check("delivery total includes the 49 fee (2 x 170 + 95 + 49 = 484)", "₱484.00" in r.text and "Delivery fee" in r.text)
oid2 = order_id(cashier, no2)
act(kitchen, oid2, status="Preparing"); act(kitchen, oid2, status="Ready")
r = cashier.get(BASE + "/order_view.php?id=%d" % oid2)
check("ready delivery order offers Out for Delivery, not Completed", "Mark as Out for Delivery" in r.text and "Mark as Completed" not in r.text)
act(cashier, oid2, status="Out for Delivery")
check("customer sees Out for delivery", 'class="now">Out for delivery' in c.get(BASE + "/track.php", params={"no": no2, "phone": "09181234567"}).text)
act(cashier, oid2, action="paid")
r = act(cashier, oid2, status="Completed")
check("delivery order completed after payment", "Order marked as Completed" in r.text and "Ref 1012345678901" in r.text)

# --- cancel ------------------------------------------------------------
add(c, 10, 3)
r = checkout(c, customer_name="Joy Flores", phone="09201112222", order_type="Dine-in", table_no="7")
no3 = re.search(r"Your order (ORD-\d{6}-\d{3})", r.text).group(1)
oid3 = order_id(cashier, no3)
r = act(cashier, oid3, status="Cancelled", reason="")
check("cancelling needs a reason", "give a reason" in r.text)
r = act(cashier, oid3, status="Cancelled", reason="Customer left before ordering was confirmed")
check("cashier cancels with a reason", "Order marked as Cancelled" in r.text and "Reason: Customer left" in r.text)
r = act(cashier, oid3, action="paid")
check("a cancelled order cannot be paid", "cancelled order cannot be marked as paid" in r.text)
check("customer sees the cancellation reason", "Customer left before" in c.get(BASE + "/track.php", params={"no": no3, "phone": "09201112222"}).text)

# --- menu management ----------------------------------------------------
r = post(cashier, "menu_items.php", {"id": "3", "toggle": "1"})
check("marking an item sold out", "Availability updated." in r.text)
check("sold out item shows on the menu without an add button", "Sold out today" in c.get(BASE + "/index.php?q=Tapa").text)
check("sold out item cannot be added", "not available" in add(c, 3).text)
add(c, 2, 1)
post(cashier, "menu_items.php", {"id": "2", "toggle": "1"})
r = c.get(BASE + "/cart.php")
check("cart drops an item that became unavailable", "no longer available: Pork Sinigang" in r.text)
post(cashier, "menu_items.php", {"id": "2", "toggle": "1"}); post(cashier, "menu_items.php", {"id": "3", "toggle": "1"})
r = post(cashier, "item_form.php?id=1", {"name": "Chicken Adobo with Rice", "category_id": "1", "price": "abc", "description": "x", "is_available": "on"}, get_page="item_form.php?id=1")
check("invalid price is rejected", "Enter a price greater than 0" in r.text)
r = post(cashier, "item_form.php?id=1", {"name": "Chicken Adobo with Rice", "category_id": "1", "price": "145", "description": "Braised in soy sauce, vinegar and garlic", "is_available": "on"}, get_page="item_form.php?id=1")
check("price change saved", "Menu item saved." in r.text and "₱145.00" in r.text)
r = cashier.get(BASE + "/order_view.php?id=%d" % oid1)
check("old orders keep the original price", "₱135.00" in r.text and "₱270.00" in r.text)
r = post(admin, "item_form.php", {"name": "Garlic Rice", "category_id": "1", "price": "25", "description": "Extra cup of garlic fried rice", "is_available": "on"})
check("admin adds a new menu item", "Garlic Rice" in r.text)
r = post(admin, "item_form.php", {"name": "Garlic Rice", "category_id": "1", "price": "25", "description": "", "is_available": "on"})
check("duplicate item names are rejected", "already has this name" in r.text)
r = post(admin, "categories.php", {"name": "Combo Meals", "sort_order": "6"})
check("admin adds a category", "Category saved." in r.text and "Combo Meals" in r.text)

# --- reports, dashboard, receipt, users, settings ----------------------
r = cashier.get(BASE + "/reports.php")
check("reports show completed sales (270 + 484 = 754)", "₱754.00" in r.text and "2 / 3" in r.text)
check("average order value is 377", "₱377.00" in r.text)
r = cashier.get(BASE + "/reports.php", params={"export": "csv"})
check("CSV export has a header and 3 orders", r.headers.get("Content-Type", "").startswith("text/csv") and r.text.count("\n") == 4)
r = cashier.get(BASE + "/dashboard.php")
check("dashboard shows today's 3 orders and 754 in sales", '<div class="num">3</div>' in r.text and "₱754.00" in r.text)
r = cashier.get(BASE + "/receipt.php?id=%d" % oid2)
check("receipt shows items, fee, total and GCash reference", all(t in r.text for t in ["Lechon Kawali", "Delivery fee", "₱484.00", "1012345678901", "(PAID)"]))
r = post(admin, "user_form.php", {"full_name": "Liza Garcia", "username": "liza", "role": "kitchen", "password": "short", "is_active": "on"})
check("short passwords are rejected", "at least 8 characters" in r.text)
r = post(admin, "user_form.php", {"full_name": "Liza Garcia", "username": "liza", "role": "kitchen", "password": "kitchenpass1", "is_active": "on"})
check("admin adds a kitchen user who can log in", "Liza Garcia" in r.text and login("liza", "kitchenpass1").ok)
r = post(admin, "user_form.php?id=1", {"full_name": "Nena Villanueva", "username": "admin", "role": "cashier", "password": "", "is_active": "on"}, get_page="user_form.php?id=1")
check("admin cannot demote their own account", "cannot deactivate or demote" in r.text)
r = post(admin, "settings.php", {"restaurant_name": "Kusina ni Aling Nena", "address": "123 Rizal Street, Poblacion", "phone": "0917 555 0123",
                                 "delivery_fee": "abc", "min_delivery_order": "300", "tables": "12"})
check("invalid delivery fee is rejected", "Enter an amount" in r.text)
r = post(admin, "settings.php", {"restaurant_name": "Kusina ni Aling Nena", "address": "123 Rizal Street, Poblacion", "phone": "0917 555 0123",
                                 "delivery_fee": "59", "min_delivery_order": "300", "tables": "12"})
check("settings saved and the menu shows the new fee", "Settings saved." in r.text and "Delivery fee ₱59.00" in c.get(BASE + "/index.php").text)
post(admin, "settings.php", {"restaurant_name": "Kusina ni Aling Nena", "address": "123 Rizal Street, Poblacion", "phone": "0917 555 0123",
                             "delivery_fee": "49", "min_delivery_order": "300", "tables": "12"})
r = cashier.get(BASE + "/logout.php")
check("logout returns to login", r.url.endswith("login.php") and cashier.get(BASE + "/dashboard.php").url.endswith("login.php"))

print("\n%d passed, %d failed" % (passed, failed))
sys.exit(1 if failed else 0)
