/** Slug kategori menu; sama dengan MenuItem::CATEGORIES (backend) & FE pelanggan. */
export const MENU_CATEGORIES = [
  { id: 'makanan-utama', name: 'Makanan Utama' },
  { id: 'sate-bakaran', name: 'Sate & Bakaran' },
  { id: 'hidangan-berkuah', name: 'Hidangan Berkuah' },
  { id: 'kudapan-snack', name: 'Kudapan & Snack' },
  { id: 'minuman-dessert', name: 'Minuman & Penutup' }
];

export function categoryName(id) {
  return MENU_CATEGORIES.find((c) => c.id === id)?.name || 'Makanan Utama';
}
