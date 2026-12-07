import susu from './assets/st001-product-1.jpeg';
import carrot from './assets/st001-product-2.jpeg';
import cabbage from './assets/st001-product-3.jpeg';
import potato from './assets/st001-product-4.jpeg';
const images: Record<string, string> = { 'asset:product-1': susu, 'asset:product-2': carrot, 'asset:product-3': cabbage, 'asset:product-4': potato };
export function productImageUrl(value: string | null) { return value ? images[value] ?? (/^data:image\/(?:jpeg|png|webp);base64,/.test(value) ? value : undefined) : undefined; }
