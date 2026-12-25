import { createInertiaApp } from '@inertiajs/react';
import AdminLayout from '@/layouts/admin';
import AppLayout from '@/layouts/app';
import PlainLayout from '@/layouts/plain';

// This one prints, so it brings no frame of its own.
const BARE = ['analyses/report'];
const PLAIN = /^companies\/|^(error|sign-in-problem|admin\/login)$/;

const appTitle = document.querySelector<HTMLMetaElement>('meta[name="app-title"]')?.content ?? '';

void createInertiaApp({
    title: (title) => (title ? `${title} · ${appTitle}` : appTitle),
    layout: (name) => (BARE.includes(name) ? null : PLAIN.test(name) ? PlainLayout : name.startsWith('admin/') ? AdminLayout : AppLayout),
    strictMode: true,
    progress: { color: 'var(--gecko)' },
});
