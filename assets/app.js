(() => {
  document.addEventListener("DOMContentLoaded", () => {
    // ======================================================
    // ⚙️ CONFIGURATION
    // ======================================================
    const CONFIG = (() => {
      try {
        const el = document.getElementById("pos-config");
        return el ? JSON.parse(el.textContent) : {};
      } catch (err) {
        console.warn("Invalid POS config:", err);
        return {};
      }
    })();

    Object.assign(CONFIG, {
      SIZE_MULT: CONFIG.SIZES ?? { Short: 1, Tall: 1.2, Grande: 1.4, Venti: 1.6 },
      POS_TAX: CONFIG.POS_TAX ?? 0.12,
      SAVE_URL: CONFIG.SAVE_ORDER_URL ?? "save_order.php",
      KEYS: { CART: "pos_cart", CASH: "pos_cash", SEL: "pos_selections" },
      APP_VERSION: CONFIG.APP_VERSION ?? "v1",
    });
    CONFIG.STORAGE_PREFIX = `pos_${CONFIG.APP_VERSION}_`;

    const DRINK_CATEGORIES = ["coffee", "non-coffee"];
    const CACHE_TTL_MS = 1000 * 60 * 3; // 3 minutes

    // ======================================================
    // 🔹 ELEMENT HELPERS
    // ======================================================
    const els = {
      cartBody: "cart-body",
      subtotal: "subtotal",
      tax: "tax",
      total: "total",
      cash: "cash",
      change: "change",
      clear: "clear-cart",
      checkout: "checkout",
      msg: "pos-message",
      search: "product-search",
      salesTable: "sales-body",
      salesSearch: "sales-search",
      productBody: "product-body",
    };

    const el = (key) => document.getElementById(els[key]);

    const getProducts = () => Array.from(document.querySelectorAll(".product"));

    // ======================================================
    // 🔹 UTILITIES
    // ======================================================
    const Utils = {
      currency: (n) => (+n || 0).toFixed(2),
      escape: (s) =>
        String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c])),
      notify(msg, type = "info", duration = 2500) {
        const m = el("msg");
        if (!m) return console.log(`[${type}] ${msg}`);
        m.textContent = msg;
        m.className = `msg ${type}`;
        m.setAttribute("role", "alert");
        clearTimeout(m._timeout);
        m._timeout = setTimeout(() => {
          m.textContent = "";
          m.className = "msg";
        }, duration);
      },
      raf(fn) {
        window.requestAnimationFrame ? requestAnimationFrame(fn) : setTimeout(fn, 16);
      },
      async safeJSON(res) {
        try {
          return await res.json();
        } catch {
          try {
            const txt = await res.text();
            return { ok: false, text: txt };
          } catch {
            return { ok: false };
          }
        }
      },
      debounce(fn, ms = 200) {
        let t;
        return (...args) => {
          clearTimeout(t);
          t = setTimeout(() => fn(...args), ms);
        };
      },
      normCat: (c) => (typeof c === "string" ? c.trim().toLowerCase() : ""),
    };

    // ======================================================
    // 💾 LOCAL STORAGE
    // ======================================================
    const Storage = {
      key(k) {
        return `${CONFIG.STORAGE_PREFIX}${k}`;
      },
      save(k, v) {
        try {
          localStorage.setItem(this.key(k), JSON.stringify(v));
        } catch (e) {
          console.warn("Storage save failed:", e);
        }
      },
      load(k, fallback) {
        try {
          const v = localStorage.getItem(this.key(k));
          return v ? JSON.parse(v) : fallback;
        } catch {
          return fallback;
        }
      },
      remove(k) {
        try {
          localStorage.removeItem(this.key(k));
        } catch {}
      },
      cleanupOld() {
        try {
          for (const k of Object.keys(localStorage)) {
            if (k.startsWith("pos_") && !k.startsWith(CONFIG.STORAGE_PREFIX)) localStorage.removeItem(k);
          }
        } catch {}
      },
    };
    Storage.cleanupOld();

    // ======================================================
    // 🛒 POS INITIALIZATION
    // ======================================================
    if (document.querySelector(".products-section")) initPOS();

    function initPOS() {
      // ---------------------------
      // 🧾 CART MODULE
      // ---------------------------
      const Cart = {
        list: Storage.load(CONFIG.KEYS.CART, []),

        calcTotals(total) {
          const subtotal = +(total / (1 + CONFIG.POS_TAX)).toFixed(2);
          const tax = +(total - subtotal).toFixed(2);
          return { subtotal, tax, total };
        },

        findKey(item) {
          return `${item.id}|${item.size ?? ""}|${item.option ?? ""}`;
        },

        add(item) {
          item.price = Number(item.price) || 0;
          item.qty = Number(item.qty) || 1;
          const key = this.findKey(item);
          const existing = this.list.find((i) => i.key === key);
          if (existing) existing.qty += item.qty;
          else this.list.push({ ...item, key });
          Utils.raf(() => this.render());
        },

        changeQty(i, op) {
          const item = this.list[i];
          if (!item) return;
          item.qty = op === "inc" ? item.qty + 1 : Math.max(1, item.qty - 1);
          this.render();
        },

        remove(i) {
          this.list.splice(i, 1);
          this.render();
          Utils.notify("Item removed", "info");
        },

        clear(purgeCash = true) {
          if (!confirm("Clear cart?")) return;
          this.list = [];
          if (purgeCash) Storage.remove(CONFIG.KEYS.CASH);
          const c = el("cash");
          if (c) c.value = "";
          this.render();
          Utils.notify("Cart cleared", "ok");
        },

        render() {
          const body = el("cartBody");
          if (!body) return;
          body.innerHTML = "";

          if (!this.list.length) {
            body.innerHTML = `<tr><td colspan="5" class="cart-empty">🛒 Cart is empty.</td></tr>`;
            if (el("subtotal")) el("subtotal").textContent = "0.00";
            if (el("tax")) el("tax").textContent = "0.00";
            if (el("total")) el("total").textContent = "0.00";
            Checkout.updateChange();
            return;
          }

          const frag = document.createDocumentFragment();
          let total = 0;

          this.list.forEach((it, idx) => {
            const line = it.price * it.qty;
            total += line;

            const tr = document.createElement("tr");
            tr.innerHTML = `
              <td>
                ${Utils.escape(it.name)}<br>
                <small>${Utils.escape(it.size || "-")} / ${Utils.escape(it.option || "-")}</small>
              </td>
              <td>
                <button class="qty-btn" data-idx="${idx}" data-op="dec" aria-label="Decrease quantity">−</button>
                <span aria-live="polite">${it.qty}</span>
                <button class="qty-btn" data-idx="${idx}" data-op="inc" aria-label="Increase quantity">+</button>
              </td>
              <td>₱${Utils.currency(it.price)}</td>
              <td><strong>₱${Utils.currency(line)}</strong></td>
              <td><button class="remove-btn" data-idx="${idx}" aria-label="Remove item">❌</button></td>
            `;
            frag.appendChild(tr);
          });

          body.appendChild(frag);

          const { subtotal, tax } = this.calcTotals(total);
          if (el("subtotal")) el("subtotal").textContent = Utils.currency(subtotal);
          if (el("tax")) el("tax").textContent = Utils.currency(tax);
          if (el("total")) el("total").textContent = Utils.currency(total);

          Storage.save(CONFIG.KEYS.CART, this.list);
          Checkout.updateChange();
        },
      };

      // ---------------------------
      // 🧩 PRODUCTS MODULE
      // ---------------------------
      const Products = {
        selections: Storage.load(CONFIG.KEYS.SEL, {}),

        isDrinkByCategory(cat) {
          return DRINK_CATEGORIES.includes(Utils.normCat(cat));
        },

        saveSelection(id, sel) {
          this.selections[id] = sel;
          Storage.save(CONFIG.KEYS.SEL, this.selections);
        },

        toggle(container, selector, btn) {
          container.querySelectorAll(selector).forEach((b) => {
            const active = b === btn;
            b.classList.toggle("active", active);
            b.setAttribute("aria-pressed", String(active));
          });

          const pid = container.dataset.id;
          const sizeBtn = container.querySelector(".size-btn.active");
          const optBtn = container.querySelector(".option-btn.active");

          this.saveSelection(pid, {
            size: sizeBtn?.dataset.size || null,
            option: optBtn?.dataset.option || null,
          });

          this.updatePreview(container);
        },

        updatePreview(container) {
          const base = parseFloat(container.dataset.price) || 0;
          const sizeBtn = container.querySelector(".size-btn.active");
          const optBtn = container.querySelector(".option-btn.active");
          const final = container.querySelector(".final-price");

          if (!final) return;

          const cat = Utils.normCat(container.dataset.category || container.closest(".category-section")?.dataset.categorySection);

          if (!this.isDrinkByCategory(cat)) {
            final.textContent = `₱${Utils.currency(base)}`;
            container.querySelectorAll(".size-btn, .option-btn").forEach((b) => b.setAttribute("aria-hidden", "true"));
            return;
          }

          container.querySelectorAll(".size-btn, .option-btn").forEach((b) => b.removeAttribute("aria-hidden"));

          if (sizeBtn && optBtn) {
            const mult = CONFIG.SIZE_MULT[sizeBtn.dataset.size] || 1;
            final.textContent = `₱${Utils.currency(base * mult)} (${sizeBtn.dataset.size}, ${optBtn.dataset.option})`;
          } else {
            final.textContent = "Select size & option";
          }
        },

        restore() {
          getProducts().forEach((p) => {
            const pid = p.dataset.id;
            const sel = this.selections[pid];
            if (!sel) return;
            if (sel.size) p.querySelector(`.size-btn[data-size="${CSS.escape(sel.size)}"]`)?.classList.add("active");
            if (sel.option) p.querySelector(`.option-btn[data-option="${CSS.escape(sel.option)}"]`)?.classList.add("active");
            this.updatePreview(p);
          });
        },
      };

      // ---------------------------
      // 💳 CHECKOUT MODULE
      // ---------------------------
      const Checkout = {
        updateChange() {
          const totalEl = el("total");
          const cashEl = el("cash");
          if (!totalEl || !cashEl) return;
          const total = parseFloat(totalEl.textContent) || 0;
          const cash = parseFloat(cashEl.value) || 0;
          if (el("change")) el("change").textContent = Utils.currency(Math.max(0, cash - total));
        },

        async safePost(url, payload) {
          try {
            const ctrl = new AbortController();
            const timeout = setTimeout(() => ctrl.abort(), 10000);
            const res = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(payload), signal: ctrl.signal });
            clearTimeout(timeout);
            return await Utils.safeJSON(res);
          } catch (err) {
            console.error("Network error:", err);
            return { ok: false, message: "Network error" };
          }
        },

        async process() {
          if (!Cart.list.length) return Utils.notify("Cart is empty", "error");
          const total = parseFloat(el("total")?.textContent) || 0;
          const { subtotal, tax } = Cart.calcTotals(total);
          const cash = parseFloat(el("cash")?.value) || 0;
          if (cash < total) return Utils.notify("Insufficient cash", "error");

          const payload = {
            items: Cart.list.map((i) => ({
              id: +i.id,
              name: i.name,
              option: i.option || "",
              size: i.size || "",
              qty: i.qty,
              price: i.price,
              line_total: +(i.qty * i.price).toFixed(2),
            })),
            subtotal,
            tax,
            total,
            cash,
            change: +(cash - total).toFixed(2),
          };

          Utils.notify("Saving order...", "info", 60000);
          const data = await this.safePost(CONFIG.SAVE_URL, payload);
          if (data.ok) {
            Utils.notify(`Order saved: ${data.order_ref || "—"}`, "ok");
            Cart.clear(true);
          } else {
            Utils.notify(data.message || "Save failed", "error");
          }
        },
      };

      // ---------------------------
      // 🧠 EVENT HANDLERS
      // ---------------------------
      document.addEventListener("click", (e) => {
        const prod = e.target.closest(".product");
        if (prod) {
          const cat = Utils.normCat(prod.dataset.category || prod.closest(".category-section")?.dataset.categorySection);

          // size / option toggle
          const sizeBtn = e.target.closest(".size-btn");
          if (sizeBtn && Products.isDrinkByCategory(cat)) return Products.toggle(prod, ".size-btn", sizeBtn);

          const optBtn = e.target.closest(".option-btn");
          if (optBtn && Products.isDrinkByCategory(cat)) return Products.toggle(prod, ".option-btn", optBtn);

          // add to cart
          const addBtn = e.target.closest(".add-to-cart");
          if (addBtn) {
            const basePrice = parseFloat(prod.dataset.price) || 0;
            let price = basePrice;
            let size = "";
            let option = "";

            if (Products.isDrinkByCategory(cat)) {
              const activeSize = prod.querySelector(".size-btn.active");
              const activeOpt = prod.querySelector(".option-btn.active");
              if (!activeSize || !activeOpt) return Utils.notify("Select size & option first", "error");
              size = activeSize.dataset.size;
              option = activeOpt.dataset.option;
              price = basePrice * (CONFIG.SIZE_MULT[size] || 1);
              Cart.add({ id: prod.dataset.id, name: prod.dataset.name || prod.dataset.title || "Drink", size, option, price: +price.toFixed(2), qty: 1 });
            } else {
              const qty = addBtn.dataset.qty ? Math.max(1, parseInt(addBtn.dataset.qty, 10) || 1) : 1;
              Cart.add({ id: prod.dataset.id, name: prod.dataset.name || prod.dataset.title || "Item", size, option, price: +price.toFixed(2), qty });
            }
            return Utils.notify(`${prod.dataset.name || prod.dataset.title || "Item"} added`, "ok", 900);
          }
        }

        // cart controls
        if (e.target.classList.contains("qty-btn")) Cart.changeQty(+e.target.dataset.idx, e.target.dataset.op);
        if (e.target.classList.contains("remove-btn")) Cart.remove(+e.target.dataset.idx);
        if (e.target === el("clear")) Cart.clear();
        if (e.target === el("checkout")) Checkout.process();
      });

      // keyboard: Enter to add-to-cart
      document.addEventListener("keydown", (e) => {
        if (e.key === "Enter") e.target.closest?.(".add-to-cart")?.click();
      });

      // cash input
      const cashEl = el("cash");
      if (cashEl) {
        cashEl.value = Storage.load(CONFIG.KEYS.CASH, "");
        cashEl.addEventListener("input", Utils.debounce(() => {
          Checkout.updateChange();
          Storage.save(CONFIG.KEYS.CASH, cashEl.value || "");
        }, 150));
      }

      // product search
      const searchEl = el("search");
      if (searchEl) {
        searchEl.addEventListener("input", Utils.debounce(() => {
          const q = searchEl.value.trim().toLowerCase();
          getProducts().forEach((p) => {
            const visible = !q || p.textContent.toLowerCase().includes(q);
            p.style.display = visible ? "" : "none";
            p.setAttribute("aria-hidden", visible ? "false" : "true");
          });
        }, 200));
      }

      Cart.render();
      Products.restore();
      Checkout.updateChange();
    }

    // ======================================================
    // 📦 AJAX PRODUCT SEARCH (with cache)
    // ======================================================
    (() => {
      const input = el("search");
      const body = el("productBody");
      if (!input || !body) return;
      let ctrl;

      const fetchProducts = async (q) => {
        try {
          const cacheKey = `${CONFIG.STORAGE_PREFIX}cache_${q}`;
          const cached = sessionStorage.getItem(cacheKey);
          if (cached) {
            const { html, t } = JSON.parse(cached);
            if (Date.now() - t < CACHE_TTL_MS) {
              body.innerHTML = html;
              return;
            }
            sessionStorage.removeItem(cacheKey);
          }

          if (ctrl) ctrl.abort();
          ctrl = new AbortController();
          const res = await fetch(`products.php?ajax=1&q=${encodeURIComponent(q)}`, { signal: ctrl.signal });
          if (!res.ok) throw new Error("Bad response");
          const html = await res.text();
          body.innerHTML = html || `<div class="no-results">No results</div>`;
          sessionStorage.setItem(cacheKey, JSON.stringify({ html, t: Date.now() }));
        } catch (err) {
          if (err.name !== "AbortError") {
            console.error("Search failed:", err);
            body.innerHTML = `<div class="search-error">Search failed</div>`;
          }
        }
      };

      input.addEventListener("input", Utils.debounce(() => fetchProducts(input.value.trim()), 250));
    })();

    // ======================================================
    // 📊 SALES PAGE FILTER + SORT
    // ======================================================
    const filterSalesRecords = () => {
      const table = el("salesTable");
      if (!table) return;
      const q = (el("salesSearch")?.value || "").toLowerCase();
      const filter = document.getElementById("date-filter")?.value || "all";
      const now = new Date();

      table.querySelectorAll("tr").forEach((r) => {
        const dateCell = r.querySelector("td:nth-child(7)");
        if (!dateCell) return;
        const ref = r.querySelector("td:nth-child(1)");
        const total = r.querySelector("td:nth-child(4)");
        const textMatch = !q || ref?.textContent.toLowerCase().includes(q) || total?.textContent.toLowerCase().includes(q);

        let show = textMatch;
        const date = new Date(dateCell.textContent);
        if (!isNaN(date)) {
          const diffDays = (now - date) / (1000 * 60 * 60 * 24);
          if (filter === "today") show = show && diffDays < 1;
          else if (filter === "week") show = show && diffDays < 7;
          else if (filter === "month") show = show && diffDays < 30;
        }

        r.style.display = show ? "" : "none";
      });
    };

    el("salesSearch")?.addEventListener("input", Utils.debounce(filterSalesRecords, 250));
    document.getElementById("date-filter")?.addEventListener("change", filterSalesRecords);

    // ======================================================
    // ✅ FINAL TOUCHES
    // ======================================================
    Utils.notify("POS ready", "ok", 1200);
    console.log("%c☕ Coffee POS ready!", "color:#6f4e37;font-weight:bold;");
  });
})();
