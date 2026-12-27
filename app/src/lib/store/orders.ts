import type { User } from 'firebase/auth';
import { codedError } from '#lib/auth/errors';

export type SellerOrder = {
	id: number;
	book_id: number | null;
	book_title: string;
	quantity: number;
	unit_price: number;
	total_price: number;
	customer_name: string;
	customer_phone: string;
	status: 'new' | string;
	created_at: string | null;
	book: { id: number; title: string; cover: string | null; cover_blur?: string | null; quantity: number } | null;
	library: { name: string; slug: string } | null;
};

export async function fetchOrders(user: User): Promise<SellerOrder[]> {
	const token = await user.getIdToken();
	const response = await fetch('/api/store/orders', {
		headers: { accept: 'application/json', authorization: `Bearer ${token}` }
	});

	if (response.status === 403) throw codedError('orders/no-store');
	if (!response.ok) throw codedError('orders/load-failed');

	const data = (await response.json()) as { orders?: SellerOrder[] };
	return data.orders ?? [];
}
