import { createInertiaApp } from '@inertiajs/react';
import AdminLayout from '@/layouts/admin';
import AppLayout from '@/layouts/app';
import PlainLayout from '@/layouts/plain';

// These print or fill the screen, so they bring no frame of their own.
const BARE = ['analyses/report', 'billing/invoice'];
const PLAIN = /^(auth|public|companies)\/|^error$|^admin\/login$/;

void createInertiaApp({
    title: (title) => (title ? `${title} · Tender Match Engine` : 'Tender Match Engine'),
    layout: (name) => (BARE.includes(name) ? null : PLAIN.test(name) ? PlainLayout : name.startsWith('admin/') ? AdminLayout : AppLayout),
    strictMode: true,
    progress: { color: '#0F766E' },
});
