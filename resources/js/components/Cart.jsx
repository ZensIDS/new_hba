import React, { useEffect, useMemo, useRef, useState } from "react";
import { createRoot } from "react-dom/client";
import axios from "axios";
import Swal from "sweetalert2";
import { formatRupiah } from "../utils";

// Kasir mode klik (tanpa scan, tanpa shortcut keyboard):
// "Tambah Produk" -> popup produk -> klik produk -> atur jumlah -> PRATINJAU INVOICE (disimpan sebagai draft,
// stok belum berkurang) -> di halaman pratinjau: Proses Invoice | Edit Pesanan | Hapus Draft.
// "Simpan Draft" = hold: pesanan disimpan dulu & keranjang dikosongkan untuk melayani pelanggan lain.
// Metode pembayaran & uang diterima ditentukan server (payment_methods.id = 1, dibayar pas).

const roundQty = (value) => Math.round(Number(value || 0) * 1000) / 1000;
const stepFor = (item) => Number(item?.qty_step || (item?.qty_desimal ? 0.25 : 1));
const fmtQty = (value) => String(roundQty(value)).replace(".", ",");
const lineTotal = (item) => Number(
    item.cashier_subtotal ?? Math.round(Number((Number(item.pivot?.qty || 0) * Number(item.harga_jual || 0)).toFixed(4)))
);

const ProductCard = ({ product, inCartQty, onAdd }) => {
    const stock = Number(product.total_stock || 0);
    const empty = stock <= 0;
    return (
        <button type="button" className={`pos-product${inCartQty ? " in-cart" : ""}`} disabled={empty} onClick={() => onAdd(product)}>
            {inCartQty > 0 && <span className="pos-product-badge">{fmtQty(inCartQty)}</span>}
            <span className="pos-product-name">{product.name}</span>
            {product.category_name && <span className="pos-product-cat">{product.category_name}</span>}
            <span className="pos-product-price">
                {formatRupiah(product.harga_jual)}{product.satuan ? <small> / {product.satuan}</small> : null}
            </span>
            <span className="pos-product-stock">{empty ? "Stok habis" : `Stok ${fmtQty(stock)}${product.satuan ? " " + product.satuan : ""}`}</span>
        </button>
    );
};

const Cart = () => {
    const outlet = window.outlet || {};
    const productsUrl = window.POS_PRODUCTS_URL || (outlet.id ? `/outlet/${outlet.id}/products` : "");

    const [cart, setCart] = useState([]);
    const [products, setProducts] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [loading, setLoading] = useState(false);
    const [modalOpen, setModalOpen] = useState(false);
    const [search, setSearch] = useState("");
    const [customers, setCustomers] = useState([]);
    const [customerId, setCustomerId] = useState(window.POS_RESUME_CUSTOMER ? String(window.POS_RESUME_CUSTOMER) : "");
    const [drafts, setDrafts] = useState([]);
    const [draftsOpen, setDraftsOpen] = useState(false);
    const [error, setError] = useState("");
    const [submitting, setSubmitting] = useState(false);
    const submitLock = useRef(false);
    const addQueue = useRef(Promise.resolve());
    const reqRef = useRef(null);
    const timerRef = useRef(null);

    const grandTotal = useMemo(() => cart.reduce((sum, item) => sum + lineTotal(item), 0), [cart]);
    const cartQtyById = useMemo(() => {
        const map = {};
        cart.forEach((item) => { map[item.id] = Number(item.pivot?.qty || 0); });
        return map;
    }, [cart]);

    const loadCart = () => axios.get("/cart?" + new URLSearchParams({ outlet_id: outlet.id }).toString())
        .then((response) => setCart(response.data || []))
        .catch((e) => setError(e.response?.data?.message || "Gagal memuat keranjang."));

    const loadDrafts = () => axios.get("/penjualan-drafts?" + new URLSearchParams({ outlet_id: outlet.id }).toString(), { headers: { Accept: "application/json" } })
        .then((response) => setDrafts(Array.isArray(response.data) ? response.data : []))
        .catch(() => {});

    const loadProducts = (term = "", nextPage = 1) => {
        if (!productsUrl) return;
        reqRef.current?.abort();
        const controller = new AbortController();
        reqRef.current = controller;
        const params = new URLSearchParams({ status_produk: "all", per_page: "25", compact: "1", page: String(nextPage) });
        if (term.trim()) params.set("search", term.trim());
        setLoading(true);
        axios.get(`${productsUrl}?${params.toString()}`, { headers: { Accept: "application/json" }, signal: controller.signal })
            .then((response) => {
                if (reqRef.current !== controller) return;
                const rows = Array.isArray(response.data?.data) ? response.data.data : [];
                setProducts((current) => (nextPage === 1 ? rows : [...current, ...rows]));
                setPage(nextPage);
                setLastPage(Number(response.data?.meta?.last_page || 1));
            })
            .catch((e) => {
                if (axios.isCancel(e) || e.code === "ERR_CANCELED") return;
                setError("Gagal memuat produk.");
            })
            .finally(() => {
                if (reqRef.current === controller) {
                    reqRef.current = null;
                    setLoading(false);
                }
            });
    };

    useEffect(() => {
        loadCart();
        loadDrafts();
        axios.get("/customer", { headers: { Accept: "application/json" } })
            .then((response) => setCustomers(response.data || []))
            .catch(() => {});
        return () => {
            window.clearTimeout(timerRef.current);
            reqRef.current?.abort();
        };
    }, []);

    const openModal = () => {
        setSearch("");
        setModalOpen(true);
        loadProducts("", 1);
    };

    const onSearch = (value) => {
        setSearch(value);
        window.clearTimeout(timerRef.current);
        timerRef.current = window.setTimeout(() => loadProducts(value, 1), 300);
    };

    const addProduct = (product) => {
        const code = product.barcode || product.code;
        addQueue.current = addQueue.current
            .then(() => axios.post("/cart", { barcode: code, outlet_id: outlet.id })
                .then(() => { setError(""); return loadCart(); })
                .catch((e) => setError(e.response?.data?.message || "Produk tidak dapat ditambahkan.")))
            .catch(() => {});
    };

    const changeQty = (item, qty) => axios.post("/cart-change-qty", { product_id: item.id, qty, outlet_id: outlet.id })
        .then(() => { setError(""); return loadCart(); })
        .catch((e) => setError(e.response?.data?.message || "Jumlah melebihi stok."));

    // Setelah hapus, keranjang selalu dimuat ulang dari server (sumber kebenaran).
    const removeItem = (item) => axios.post("/cart/remove", { product_id: item.id, outlet_id: outlet.id })
        .then(() => { setError(""); return loadCart(); })
        .catch((e) => setError(e.response?.data?.message || `Gagal menghapus produk (${e.response?.status || "jaringan"}).`));

    const plus = (item) => changeQty(item, roundQty(Number(item.pivot.qty) + stepFor(item)));
    const minus = (item) => {
        const next = roundQty(Number(item.pivot.qty) - stepFor(item));
        return next >= 0.001 ? changeQty(item, next) : removeItem(item);
    };

    const typeQty = (item) => {
        Swal.fire({
            title: item.name,
            input: "text",
            inputValue: fmtQty(item.pivot.qty),
            inputLabel: "Jumlah",
            showCancelButton: true,
            confirmButtonText: "Simpan",
            cancelButtonText: "Batal",
        }).then((result) => {
            if (!result.isConfirmed) return;
            let qty = roundQty(Number.parseFloat(String(result.value).replace(",", ".")));
            if (!Number.isFinite(qty) || qty <= 0) return;
            if (!item.qty_desimal) qty = Math.max(1, Math.round(qty));
            changeQty(item, qty);
        });
    };

    const clearCart = () => {
        if (!cart.length) return;
        axios.post("/cart/clear", { outlet_id: outlet.id })
            .then(() => { setError(""); return loadCart(); })
            .catch((e) => setError(e.response?.data?.message || `Gagal mengosongkan pesanan (${e.response?.status || "jaringan"}).`));
    };

    // Simpan keranjang sebagai draft (stok TIDAK berkurang, nomor invoice belum dibuat).
    const saveDraft = (goPreview) => {
        if (submitLock.current || submitting) return;
        if (!cart.length) { setError("Belum ada produk di pesanan."); return; }

        submitLock.current = true;
        setSubmitting(true);
        setError("");
        axios.post("/penjualan-drafts", {
            outlet_id: outlet.id,
            customer_id: customerId || null,
        }).then((response) => {
            if (goPreview) {
                // Tetap terkunci sampai halaman pindah supaya tidak tersimpan dobel.
                const url = new URL(response.data.preview_url, window.location.origin);
                window.location.href = url.pathname + url.search;
                return;
            }
            submitLock.current = false;
            setSubmitting(false);
            setCustomerId("");
            loadCart();
            loadDrafts();
            Swal.fire({ icon: "success", title: "Draft tersimpan", text: "Pesanan disimpan. Stok belum berkurang.", timer: 1800, showConfirmButton: false });
        }).catch((e) => {
            submitLock.current = false;
            setSubmitting(false);
            const errors = e.response?.data?.errors;
            setError((errors && Object.values(errors).flat().join(" ")) || e.response?.data?.message || "Gagal menyimpan draft.");
        });
    };

    const resumeDraft = (draft, replace = false) => axios.post(`/penjualan-drafts/${draft.id}/resume`, { outlet_id: outlet.id, replace }, { headers: { Accept: "application/json" } })
        .then((response) => {
            setError("");
            setCustomerId(response.data.customer_id ? String(response.data.customer_id) : "");
            setDraftsOpen(false);
            loadCart();
            loadDrafts();
        })
        .catch((e) => {
            if (e.response?.data?.need_replace) {
                Swal.fire({
                    icon: "question",
                    title: "Keranjang masih berisi",
                    text: "Ganti isi keranjang dengan draft ini? Pesanan yang sedang dibuat akan dikosongkan (tidak tersimpan).",
                    showCancelButton: true,
                    confirmButtonText: "Ganti",
                    cancelButtonText: "Batal",
                }).then((result) => { if (result.isConfirmed) resumeDraft(draft, true); });
                return;
            }
            setError(e.response?.data?.message || "Gagal membuka draft.");
            loadDrafts();
        });

    const deleteDraft = (draft) => {
        Swal.fire({
            icon: "warning",
            title: "Hapus draft?",
            text: "Stok tidak berubah. Draft yang dihapus tidak bisa dikembalikan.",
            showCancelButton: true,
            confirmButtonText: "Hapus",
            cancelButtonText: "Batal",
        }).then((result) => {
            if (!result.isConfirmed) return;
            axios.delete(`/penjualan-drafts/${draft.id}`, { headers: { Accept: "application/json" } })
                .then(() => loadDrafts())
                .catch((e) => { setError(e.response?.data?.message || "Gagal menghapus draft."); loadDrafts(); });
        });
    };

    return (
        <div className="pos-easy">
            <div className="pos-easy-head">
                <button type="button" className="btn btn-primary pos-easy-add" onClick={openModal}>
                    <i className="fa fa-plus"></i> Tambah Produk
                </button>
                <button type="button" className="btn btn-default" onClick={clearCart} disabled={!cart.length}>
                    <i className="fa fa-trash"></i> Kosongkan
                </button>
                <button type="button" className="btn btn-default" onClick={() => { loadDrafts(); setDraftsOpen(true); }}>
                    <i className="fa fa-clock-o"></i> Draft{drafts.length > 0 && <span className="label label-warning" style={{ marginLeft: 6 }}>{drafts.length}</span>}
                </button>
            </div>

            <div className="pos-easy-items">
                {!cart.length && <p className="text-muted text-center" style={{ marginTop: 40 }}>Klik "Tambah Produk" untuk memilih produk.</p>}
                {cart.map((item) => (
                    <div className="pos-easy-item" key={item.id}>
                        <div className="pos-easy-item-top">
                            <span className="pos-easy-item-name">
                                {item.name}
                                {item.category_name && <span className="label label-default" style={{ marginLeft: 8, fontWeight: 400 }}>{item.category_name}</span>}
                            </span>
                            <button type="button" className="btn btn-link text-danger" onClick={() => removeItem(item)} aria-label={`Hapus ${item.name}`}>
                                <i className="fa fa-times"></i>
                            </button>
                        </div>
                        <div className="pos-easy-item-bottom">
                            <div className="pos-easy-qty">
                                <button type="button" className="btn btn-default" onClick={() => minus(item)}><i className="fa fa-minus"></i></button>
                                <button type="button" className="pos-easy-qty-val" onClick={() => typeQty(item)} title="Klik untuk ketik jumlah">
                                    {fmtQty(item.pivot.qty)}
                                </button>
                                <button type="button" className="btn btn-default" onClick={() => plus(item)}><i className="fa fa-plus"></i></button>
                                {item.satuan && <span className="pos-easy-unit">{item.satuan}</span>}
                            </div>
                            <div className="pos-easy-item-price">
                                <small>{formatRupiah(item.cashier_unit_price ?? item.harga_jual)}{item.satuan ? ` / ${item.satuan}` : ""}</small>
                                <b>{formatRupiah(lineTotal(item))}</b>
                            </div>
                        </div>
                    </div>
                ))}
            </div>

            <div className="pos-easy-foot">
                <select className="form-control" value={customerId} onChange={(e) => setCustomerId(e.target.value)}>
                    <option value="">Pelanggan: Umum</option>
                    {customers.filter((c) => c.username !== "customer-umum").map((c) => (
                        <option key={c.id} value={c.id}>{c.name}</option>
                    ))}
                </select>
                <div className="pos-easy-total">
                    <span>TOTAL</span>
                    <b>{formatRupiah(grandTotal)}</b>
                </div>
                {error && <div className="alert alert-danger" style={{ margin: 0, padding: 8 }}>{error}</div>}
                <button type="button" className="btn btn-primary btn-lg btn-block pos-easy-submit" onClick={() => saveDraft(true)} disabled={submitting || !cart.length}>
                    {submitting ? "Menyimpan..." : "PRATINJAU INVOICE"}
                </button>
                <button type="button" className="btn btn-default btn-block" style={{ marginTop: 6 }} onClick={() => saveDraft(false)} disabled={submitting || !cart.length}>
                    Simpan Draft (hold)
                </button>
                <small className="text-muted" style={{ display: "block", textAlign: "center", marginTop: 4 }}>
                    Stok baru berkurang setelah invoice diproses dari halaman pratinjau.
                </small>
            </div>

            {draftsOpen && (
                <div className="pos-modal" role="dialog" aria-modal="true" onClick={() => setDraftsOpen(false)}>
                    <div className="pos-modal-box" onClick={(e) => e.stopPropagation()}>
                        <div className="pos-modal-head">
                            <b style={{ fontSize: 18 }}>Draft Penjualan</b>
                            <button type="button" className="btn btn-success btn-lg" onClick={() => setDraftsOpen(false)}>Tutup</button>
                        </div>
                        <div className="pos-modal-body" style={{ display: "block" }}>
                            {!drafts.length && <p className="text-muted text-center">Belum ada draft.</p>}
                            {drafts.map((draft) => (
                                <div className="pos-easy-item" key={draft.id}>
                                    <div className="pos-easy-item-top">
                                        <span className="pos-easy-item-name">
                                            Draft #{draft.id} &middot; {draft.customer}
                                        </span>
                                        <small className="text-muted">{draft.created_at}{draft.creator ? ` · ${draft.creator}` : ""}</small>
                                    </div>
                                    <div style={{ margin: "4px 0 8px", fontSize: 13 }}>
                                        {draft.items.join(", ")}{draft.more > 0 ? ` +${draft.more} lainnya` : ""}
                                        <span className="text-muted"> ({draft.item_count} produk)</span>
                                    </div>
                                    <div style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                                        <a className="btn btn-primary" href={draft.preview_url}>Pratinjau &amp; Proses</a>
                                        <button type="button" className="btn btn-default" onClick={() => resumeDraft(draft)}>Edit di Kasir</button>
                                        <button type="button" className="btn btn-link text-danger" onClick={() => deleteDraft(draft)}>Hapus</button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {modalOpen && (
                <div className="pos-modal" role="dialog" aria-modal="true" onClick={() => setModalOpen(false)}>
                    <div className="pos-modal-box" onClick={(e) => e.stopPropagation()}>
                        <div className="pos-modal-head">
                            <input
                                type="search"
                                className="form-control input-lg"
                                placeholder="Cari nama produk"
                                value={search}
                                onChange={(e) => onSearch(e.target.value)}
                                autoComplete="off"
                            />
                            <button type="button" className="btn btn-success btn-lg" onClick={() => setModalOpen(false)}>Selesai</button>
                        </div>
                        <div className="pos-modal-body">
                            {products.map((product) => (
                                <ProductCard key={product.id} product={product} inCartQty={cartQtyById[product.id]} onAdd={addProduct} />
                            ))}
                            {loading && <p className="text-muted text-center">Memuat produk...</p>}
                            {!loading && !products.length && <p className="text-muted text-center">Produk tidak ditemukan.</p>}
                            {!loading && page < lastPage && (
                                <button type="button" className="btn btn-default btn-block" onClick={() => loadProducts(search, page + 1)}>
                                    Muat lebih banyak
                                </button>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
};

export default Cart;

if (document.getElementById("cart")) {
    createRoot(document.getElementById("cart")).render(<Cart />);
}