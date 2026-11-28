// ===== SHARED BRAND CONFIG & ENGLISH SITE DATA =====
window.ERP_CFG = {
  brand: "antiza",
  tagline: "One Platform. Complete Business Control.",
  price: "৳0 / month",
  limit: "See plan limits",
  social: []
};

window.ERP_ICONS = {
  orders: "M21 8l-9-5-9 5v8l9 5 9-5V8zM3 8l9 5 9-5M12 13v8",
  prod: "M20 7H4l-1 5h18zM5 12v8h14v-8",
  inv: "M12 2l10 5-10 5L2 7zM2 12l10 5 10-5M2 17l10 5 10-5",
  cour: "M1 6h13v10H1zM14 10h4l3 3v3h-7M6 19.5a1.5 1.5 0 100-3 1.5 1.5 0 000 3zM17 19.5a1.5 1.5 0 100-3 1.5 1.5 0 000 3z",
  fin: "M3 6h18v13H3zM3 10h18M16 15h2",
  cust: "M16 20v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 10a4 4 0 100-8 4 4 0 000 8zM22 20v-2a4 4 0 00-3-3.9M16 2.1a4 4 0 010 7.8",
  team: "M12 2l8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5z",
  rep: "M3 3v18h18M7 15l4-4 3 3 5-6",
  doc: "M6 2h9l5 5v15H6zM14 2v6h6M9 13h8M9 17h8",
  mob: "M7 2h10v20H7zM11 18h2",
  ok: "M5 12l5 5 9-10",
  sup: "M3 9l9-6 9 6v11H3zM9 20v-6h6v6"
};

window.ERP_ic = k => `<svg class="ic" viewBox="0 0 24 24"><path d="${window.ERP_ICONS[k] || window.ERP_ICONS.orders}"/></svg>`;

const P = "M0,90 C30,80 40,60 70,66 S110,30 140,44 S190,70 220,38 S270,14 300,22";
const tb = (h, r) => `<div class="ts"><table class="t"><tr>${h.map(x => `<th>${x}</th>`).join("")}</tr>${r.map(x => `<tr>${x.map(c => `<td>${c}</td>`).join("")}</tr>`).join("")}</table></div>`;
const bg = (t, c) => `<span class="bg ${c}">${t}</span>`;
const br = a => a.map(([l, v]) => `<div class="br"><span>${l}</span><i><u style="--w:${v}%"></u></i><em>${v}%</em></div>`).join("");
const ch = () => `<svg class="cs" viewBox="0 0 300 110" preserveAspectRatio="none"><path d="${P} V110 H0Z" fill="url(#ca)"/><path class="ln" d="${P}" fill="none" stroke="url(#cl)" stroke-width="2.5"/></svg>`;
const pc = (n, c, s, v) => `<div class="pc"><div class="ph"></div><b>${n}</b><div class="sw">${c.map(x => `<i style="background:${x}"></i>`).join("")}</div><small>Sizes ${s}</small><div class="br" style="grid-template-columns:1fr 40px"><i><u style="--w:${v}%"></u></i><em>${v}%</em></div></div>`;
const st = (l, v) => `<div class="pc"><small>${l}</small><b style="display:block;font-size:20px">${v}</b></div>`;
const tm = (n, r, p) => `<div class="pc"><div class="pf"><div class="av">${n.slice(0, 1)}</div><div><b>${n}</b><small>${r}</small></div></div>${p.map(([l, o]) => `<button type="button" class="tgl ${o ? "on" : ""}" onclick="this.classList.toggle('on')"><span>${l}</span><i></i></button>`).join("")}</div>`;

window.ERP_HELPERS = { tb, bg, br, ch, pc, st, tm };

window.ERP_FEATURES = [
  {
    id: "orders", name: "Orders", cat: "operations", headline: "Every Order. Under Control.",
    desc: "Manage your entire order workflow from one centralized dashboard.",
    bullets: ["Create, search, edit, and manage orders", "Track order status", "See which staff member created each order", "Identify order sources and sales channels", "Monitor order processing from start to delivery"],
    render: () => tb(["Order", "Customer", "Value", "Source", "Status", "By"], [["#1042", "Customer A", "৳2,450", "Facebook", bg("Delivered", "g"), "Staff 1"], ["#1043", "Customer B", "৳3,100", "Website", bg("Processing", "bl"), "Staff 2"], ["#1044", "Customer C", "৳1,850", "Phone", bg("Pending", "y"), "Staff 1"], ["#1045", "Customer D", "৳4,200", "Website", bg("Dispatched", "bl"), "Staff 3"], ["#1046", "Customer E", "৳2,990", "Facebook", bg("Returned", "r"), "Staff 2"]])
  },
  {
    id: "prod", name: "Products", cat: "catalog", headline: "Your Products, Perfectly Organized.",
    desc: "Keep every item, variation, and brand in order.",
    bullets: ["Manage products and SKUs in one place", "Organize products by brand and category", "Upload and preview product images", "Manage sizes, colors, and variations", "View available stock by variation"],
    render: () => `<div class="g3">${pc("Product A", ["#c8a27a", "#222", "#7a4b2a"], "39–43", 72) + pc("Product B", ["#fff", "#4338CA"], "38–42", 45) + pc("Product C", ["#222", "#7C3AED", "#0284C7"], "40–44", 18)}</div>`
  },
  {
    id: "inv", name: "Inventory", cat: "operations", headline: "Know Your Stock Before It Runs Out.",
    desc: "Monitor availability across products and warehouses.",
    bullets: ["Monitor inventory levels", "Manage multiple warehouses", "Review a complete stock movement log", "Receive low-stock alerts", "Control inventory by product and variation"],
    render: () => `<div class="al">${bg("Low stock", "r")} Product C · Size 43 is running low</div>${br([["Warehouse A", 78], ["Warehouse B", 52], ["Product C", 14], ["Product A", 66]])}${tb(["Movement", "Qty", "Type"], [["Product A", "+120", bg("In", "g")], ["Product B", "−8", bg("Out", "bl")], ["Product C", "−3", bg("Out", "bl")]])}`
  },
  {
    id: "cust", name: "Customers", cat: "growth", headline: "Turn Customer Data Into Business Insight.",
    desc: "Understand who buys, how often, and how their deliveries went.",
    bullets: ["View detailed customer profiles", "Review complete purchase histories", "Track repeat purchases", "Review delivery and return history", "See every order associated with a customer"],
    render: () => `<div class="pf"><div class="av">C</div><div><b>Customer A</b><small>Repeat customer</small></div></div><div class="g3">${st("Orders", "12") + st("Repeat", "Yes") + st("Delivered", "11")}</div>${tb(["Order", "Value", "Status"], [["#1042", "৳2,450", bg("Delivered", "g")], ["#0988", "৳1,900", bg("Delivered", "g")], ["#0871", "৳3,300", bg("Returned", "r")]])}`
  },
  {
    id: "cour", name: "Couriers", cat: "operations", headline: "Your Delivery Operations, Connected.",
    desc: "Dispatch and follow parcels from the same workspace.",
    bullets: ["Connect supported courier accounts", "Create and dispatch parcels", "Track parcel status", "Retrieve available courier charges", "Monitor delivery performance"],
    render: () => [["P-2031", "In transit", 66], ["P-2032", "Delivered", 100], ["P-2033", "Dispatched", 25]].map(([i, s, v]) => `<div class="pc" style="margin-bottom:8px"><b>Parcel ${i}</b> <small>· ${s}</small><div class="br" style="grid-template-columns:1fr 40px"><i><u style="--w:${v}%"></u></i><em>${v}%</em></div></div>`).join("") + `<small class="nt">Courier availability and automatic data retrieval depend on supported services and correct configuration.</small>`
  },
  {
    id: "fin", name: "Finance", cat: "finance", headline: "Know Where Every Taka Goes.",
    desc: "Follow income, expenses, and accounts in one place.",
    bullets: ["Track income across channels", "Organize expenses by category", "Manage purchases and supplier payments", "Control multiple account ledgers", "Review clear financial reports"],
    render: () => ch() + br([["Purchases", 48], ["Courier", 22], ["Marketing", 18], ["Operations", 12]]) + tb(["Transaction", "Amount", "Type"], [["Order payment", "+৳2,450", bg("Income", "g")], ["Supplier payment", "−৳9,000", bg("Expense", "r")]])
  },
  {
    id: "sup", name: "Suppliers", cat: "catalog", headline: "Keep Your Supply Chain Organized.",
    desc: "Manage supplier details, purchase orders, and payments together.",
    bullets: ["Keep a central supplier directory", "Review purchase records by supplier", "Track outstanding and completed payments", "View complete purchase histories"],
    render: () => tb(["Supplier", "Latest PO", "Payment"], [["Supplier A", "PO-210", bg("Paid", "g")], ["Supplier B", "PO-211", bg("Partial", "y")], ["Supplier C", "PO-212", bg("Due", "r")]]) + br([["Supplier A", 100], ["Supplier B", 60], ["Supplier C", 0]])
  },
  {
    id: "rep", name: "Reports", cat: "growth", headline: "Make Business Decisions With Better Data.",
    desc: "See which products sell, where orders come from, and how deliveries perform.",
    bullets: ["Review sales and order analytics", "Measure repeat purchases and retention", "Compare performance by area", "Track courier delivery success rates", "Create reports for selected dates"],
    render: () => ch() + br([["Area A", 82], ["Area B", 64], ["Area C", 41], ["Courier success", 88]])
  },
  {
    id: "team", name: "Team", cat: "team", headline: "Your Team. Your Rules.",
    desc: "Give each staff member the access they need to do their job.",
    bullets: ["Add staff accounts within your plan limit", "Assign roles to individual staff members", "Control access by page", "Manage staff permissions and activity"],
    render: () => `<div class="g3">${tm("Staff A", "Manager", [["Orders", 1], ["Finance", 1], ["Reports", 0]]) + tm("Staff B", "Sales", [["Orders", 1], ["Finance", 0], ["Reports", 0]]) + tm("Staff C", "Warehouse", [["Orders", 0], ["Inventory", 1], ["Reports", 0]])}</div>`
  },
  {
    id: "doc", name: "Invoices", cat: "finance", headline: "Professional Documents, Built Into Your Workflow.",
    desc: "Create printable order documents with your business branding.",
    bullets: ["Generate order invoices instantly", "Create printable packing and dispatch slips", "Use your business branding and logo"],
    render: () => `<div class="inv"><div class="pf"><b data-brand></b><b>INVOICE #1042</b></div><small>Billed to: Customer A</small>${tb(["Item", "Qty", "Amount"], [["Product A", "1", "৳2,200"], ["Delivery", "1", "৳250"]])}<p style="text-align:right;font-weight:800;margin-top:10px">Total ৳2,450</p></div>`
  },
  {
    id: "mob", name: "Mobile", cat: "team", headline: "Your Business Goes Wherever You Do.",
    desc: "Use a responsive workspace with flexible theme customization on any screen.",
    bullets: ["Use a fast, mobile-friendly interface", "Customize your workspace theme", "Manage your business from anywhere"],
    render: () => `<div class="dv"><div class="d1"><i></i><i></i><i></i></div><div class="d2"><i></i><i></i></div><div class="d3"><i></i><i></i></div></div><div class="sw" style="justify-content:center;margin-top:16px"><i style="background:#4338CA"></i><i style="background:#7C3AED"></i><i style="background:#0284C7"></i><i style="background:#0F172A"></i></div>`
  }
];

window.ERP_PLANS = [
  { name: "Basic", key: "basic", price: 0, orders: "50", ordersNum: 50, staff: "1", staffNum: 1, suppliers: "1", channels: "1", desc: "Start organizing your business at no cost" },
  { name: "Starter", key: "starter", price: 500, orders: "500", ordersNum: 500, staff: "3", staffNum: 3, suppliers: "1", channels: "2", desc: "For small and growing online shops" },
  { name: "Standard", key: "standard", price: 1000, orders: "1,500", ordersNum: 1500, staff: "10", staffNum: 10, suppliers: "5", channels: "5", featured: true, desc: "For active teams managing daily orders" },
  { name: "Premium", key: "premium", price: 2000, orders: "2,500", ordersNum: 2500, staff: "20", staffNum: 20, suppliers: "20", channels: "10", desc: "For growing multi-channel businesses" },
  { name: "Gold", key: "gold", price: 5000, orders: "7,000", ordersNum: 7000, staff: "50", staffNum: 50, suppliers: "50", channels: "10", desc: "For larger operations and multiple warehouses" },
  { name: "Enterprise", key: "enterprise", price: 10000, orders: "Unlimited", ordersNum: 999999999, staff: "Unlimited", staffNum: 999999999, suppliers: "Unlimited", channels: "Unlimited", desc: "Full capacity for enterprise operations" }
];

window.ERP_FAQS = [
  { cat: "General", q: "What is this ERP software?", a: "It is an all-in-one business management platform for online businesses. Orders, products, inventory, customers, courier operations, finances, suppliers, reports, and your team live in one connected workspace." },
  { cat: "General", q: "Who should use this platform?", a: "Online businesses and e-commerce entrepreneurs who want to replace scattered tools and spreadsheets with one centralized system." },
  { cat: "Operations", q: "Can I manage all my online orders here?", a: "Yes. Create, search, and edit orders, track their status, see which staff member created each order, and identify its source and sales channel." },
  { cat: "Operations", q: "Can I manage product sizes, colors, and stock separately?", a: "Yes. Manage brands, categories, images, and size or color variations, with separate stock levels and low-stock alerts." },
  { cat: "Operations", q: "Does the system support courier integrations?", a: "Connect supported courier accounts to create and dispatch parcels, track status, and view available charges. Availability depends on the courier service and correct configuration." },
  { cat: "Finance", q: "Can I track business income and expenses?", a: "Yes. Track income, expenses, supplier payments, purchases, and account ledgers, then review financial reports." },
  { cat: "Team & Plans", q: "Can I add multiple staff accounts?", a: "Yes. Monthly staff limits are 1 on Basic, 3 on Starter, 10 on Standard, 20 on Premium, 50 on Gold, and unlimited on Enterprise." },
  { cat: "Team & Plans", q: "Can I control staff access and permissions?", a: "Yes. Assign roles and control page access and the actions each staff member can take." },
  { cat: "General", q: "Can I use it on mobile devices?", a: "Yes. The interface is mobile-friendly and includes workspace theme customization." },
  { cat: "Finance", q: "Can I print branded business invoices?", a: "Yes. Create printable invoices and dispatch documents using your business name and logo." },
  { cat: "Team & Plans", q: "How do the subscription plans differ?", a: "Plans differ by monthly order volume (50, 500, 1,500, 2,500, 7,000, or unlimited) and staff limits. Supplier and sales channel limits also vary by plan." },
  { cat: "Team & Plans", q: "Can I upgrade as my business grows?", a: "Our plans support different stages of growth, from Basic to Enterprise. Contact our team to discuss changing plans and applicable terms." }
];
