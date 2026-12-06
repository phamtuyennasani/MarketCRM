export type Data = Record<string, unknown>;
export type Option = { id: string; label: string };
export type Field = { key: string; label: string; type?: 'text' | 'email' | 'password' | 'textarea' | 'boolean' | 'select' | 'lookup' | 'date' | 'datetime-local' | 'decimal' | 'number'; required?: boolean; max?: number; min?: number; options?: Option[]; lookup?: string; multiple?: boolean; maxChoices?: number; help?: string; default?: unknown; fields?: Field[] };
export type Column = { key: string; label: string; type?: 'number' | 'date' | 'status' | 'boolean'; link?: string };
export type Screen = { title: string; singular: string; group: string; endpoint: string; columns: Column[]; search?: boolean; active?: boolean; site?: boolean; detail?: boolean; fields?: Field[]; manage?: string; operation?: string; detailEndpoint?: string; note?: string };
export function at(value: unknown, path: string): unknown {
    return path.split('.').reduce<unknown>((current, key) => current && typeof current === 'object' ? (current as Data)[key] : undefined, value);
}
export function object(value: unknown): Data { return value && typeof value === 'object' && !Array.isArray(value) ? value as Data : {}; }
