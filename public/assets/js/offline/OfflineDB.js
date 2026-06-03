/**
 * FILE: public/assets/js/offline/OfflineDB.js
 * 
 * LOCATION: YES - Put this in public/assets/js folder
 * 
 * Directory structure:
 * public/
 * └─ assets/
 *    └─ js/
 *       ├─ common.js              (existing)
 *       ├─ utils.js               (existing)
 *       └─ offline/               (CREATE THIS FOLDER)
 *          └─ OfflineDB.js        (THIS FILE)
 * 
 * INCLUDE IN HTML:
 * <script src="/assets/js/offline/OfflineDB.js"></script>
 */

'use strict';

const OfflineDB = {
    DB_NAME: 'PharmaCareDB',
    DB_VERSION: 2,  // Increment this when adding stores
    db: null,

    /**
     * Initialize IndexedDB
     */
    async open() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(this.DB_NAME, this.DB_VERSION);

            request.onerror = () => reject(request.error);
            request.onsuccess = () => {
                this.db = request.result;
                resolve(this.db);
            };

            request.onupgradeneeded = (event) => {
                const db = event.target.result;

                // ────────────────────────────────────────────────────────────
                // CREATE OR UPDATE STORES
                // ────────────────────────────────────────────────────────────

                // Existing stores (if any) - keep as-is
                // Example: drugs, batches, customers

                // NEW STORES FOR PM-05 BILLING MODULE

                // Store 1: BILLS - Offline bill drafts
                if (!db.objectStoreNames.contains('bills')) {
                    const billsStore = db.createObjectStore('bills', {
                        keyPath: 'nBillId',
                        autoIncrement: true
                    });
                    billsStore.createIndex('bill_number', 'vBillNumber', { unique: true });
                    billsStore.createIndex('customer_id', 'nCustomerId', { unique: false });
                    billsStore.createIndex('status', 'nBillState', { unique: false });
                    billsStore.createIndex('created_at', 'dCreatedAt', { unique: false });
                }

                // Store 2: BILL_ITEMS - Offline line items
                if (!db.objectStoreNames.contains('bill_items')) {
                    const itemsStore = db.createObjectStore('bill_items', {
                        keyPath: 'nBillItemId',
                        autoIncrement: true
                    });
                    itemsStore.createIndex('bill_id', 'nBillId', { unique: false });
                    itemsStore.createIndex('drug_id', 'nDrugId', { unique: false });
                }

                // Store 3: CUSTOMERS - Cached customer data
                if (!db.objectStoreNames.contains('customers')) {
                    const customersStore = db.createObjectStore('customers', {
                        keyPath: 'nCustomerId',
                        autoIncrement: true
                    });
                    customersStore.createIndex('phone', 'sPhone', { unique: true });
                }
            };
        });
    },

    // ────────────────────────────────────────────────────────────────────────
    // BILLS STORE OPERATIONS
    // ────────────────────────────────────────────────────────────────────────

    bills: {
        /**
         * Save a bill draft
         */
        async save(billData) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bills'], 'readwrite');
                const store = tx.objectStore('bills');

                // Add sync metadata
                billData.sync_status = billData.sync_status || 'pending';
                billData.dCreatedAt = billData.dCreatedAt || new Date().toISOString();

                const request = store.put(billData);

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result);
            });
        },

        /**
         * Get a single bill by ID
         */
        async get(billId) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bills'], 'readonly');
                const store = tx.objectStore('bills');
                const request = store.get(billId);

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result || null);
            });
        },

        /**
         * Get all pending (unsync'd) bills
         */
        async getPending() {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bills'], 'readonly');
                const store = tx.objectStore('bills');
                const index = store.index('status');
                const request = index.getAll('DRAFT');  // Adjust status if needed

                request.onerror = () => reject(request.error);
                request.onsuccess = () => {
                    const bills = request.result.filter(b => b.sync_status === 'pending');
                    resolve(bills);
                };
            });
        },

        /**
         * Get all bills for a customer
         */
        async getByCustomer(customerId) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bills'], 'readonly');
                const store = tx.objectStore('bills');
                const index = store.index('customer_id');
                const request = index.getAll(customerId);

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result);
            });
        },

        /**
         * Update a bill (e.g., mark as synced)
         */
        async update(billId, updates) {
            const db = await OfflineDB.open();
            const bill = await this.get(billId);
            if (!bill) throw new Error(`Bill ${billId} not found`);

            const updated = { ...bill, ...updates };
            return this.save(updated);
        },

        /**
         * Delete a bill
         */
        async delete(billId) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bills'], 'readwrite');
                const store = tx.objectStore('bills');
                const request = store.delete(billId);

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(true);
            });
        },

        /**
         * Clear all bills
         */
        async clear() {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bills'], 'readwrite');
                const store = tx.objectStore('bills');
                const request = store.clear();

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(true);
            });
        }
    },

    // ────────────────────────────────────────────────────────────────────────
    // BILL_ITEMS STORE OPERATIONS
    // ────────────────────────────────────────────────────────────────────────

    billItems: {
        /**
         * Save a bill item
         */
        async save(itemData) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bill_items'], 'readwrite');
                const store = tx.objectStore('bill_items');
                const request = store.put(itemData);

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result);
            });
        },

        /**
         * Save multiple items
         */
        async saveMany(itemsArray) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bill_items'], 'readwrite');
                const store = tx.objectStore('bill_items');
                const results = [];

                itemsArray.forEach((item, index) => {
                    const request = store.put(item);
                    request.onsuccess = () => {
                        results[index] = request.result;
                        if (results.length === itemsArray.length) {
                            resolve(results);
                        }
                    };
                    request.onerror = () => reject(request.error);
                });
            });
        },

        /**
         * Get items for a bill
         */
        async getByBill(billId) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bill_items'], 'readonly');
                const store = tx.objectStore('bill_items');
                const index = store.index('bill_id');
                const request = index.getAll(billId);

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result);
            });
        },

        /**
         * Delete all items for a bill
         */
        async deleteByBill(billId) {
            const db = await OfflineDB.open();
            const items = await this.getByBill(billId);

            return new Promise((resolve, reject) => {
                const tx = db.transaction(['bill_items'], 'readwrite');
                const store = tx.objectStore('bill_items');

                items.forEach(item => {
                    store.delete(item.nBillItemId);
                });

                tx.oncomplete = () => resolve(true);
                tx.onerror = () => reject(tx.error);
            });
        }
    },

    // ────────────────────────────────────────────────────────────────────────
    // CUSTOMERS STORE OPERATIONS
    // ────────────────────────────────────────────────────────────────────────

    customers: {
        /**
         * Cache a customer
         */
        async save(customerData) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['customers'], 'readwrite');
                const store = tx.objectStore('customers');

                customerData.cached_at = customerData.cached_at || new Date().toISOString();

                const request = store.put(customerData);

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result);
            });
        },

        /**
         * Get customer by phone
         */
        async getByPhone(phone) {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['customers'], 'readonly');
                const store = tx.objectStore('customers');
                const index = store.index('phone');
                const request = index.get(phone);

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result || null);
            });
        },

        /**
         * Get all customers
         */
        async getAll() {
            const db = await OfflineDB.open();
            return new Promise((resolve, reject) => {
                const tx = db.transaction(['customers'], 'readonly');
                const store = tx.objectStore('customers');
                const request = store.getAll();

                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result);
            });
        }
    }
};

// Export for module systems (if used)
if (typeof module !== 'undefined' && module.exports) {
    module.exports = OfflineDB;
}

