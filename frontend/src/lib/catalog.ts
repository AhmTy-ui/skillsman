import { api } from './api';
import type { Category } from './types';
import { useApi } from './useApi';

// Categories and LGAs change rarely; cache them for the page lifetime.
let categoriesPromise: Promise<Category[]> | null = null;
let lgasPromise: Promise<string[]> | null = null;

export function loadCategories(): Promise<Category[]> {
  categoriesPromise ??= api.get<{ data: Category[] }>('/categories').then((r) => r.data);
  categoriesPromise.catch(() => (categoriesPromise = null));
  return categoriesPromise;
}

export function loadLgas(): Promise<string[]> {
  lgasPromise ??= api.get<{ data: string[] }>('/lgas').then((r) => r.data);
  lgasPromise.catch(() => (lgasPromise = null));
  return lgasPromise;
}

export function useCatalog() {
  return useApi(async () => {
    const [categories, lgas] = await Promise.all([loadCategories(), loadLgas()]);
    return { categories, lgas };
  }, []);
}
