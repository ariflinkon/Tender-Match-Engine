import { createInertiaApp } from '@inertiajs/react';
import AdminLayout from '@/layouts/admin';
import AppLayout from '@/layouts/app';
import PlainLayout from '@/layouts/plain';

// This one prints, so it brings no frame of its own.
const BARE = ['analyses/report'];
const PLAIN = /^companies\/|^(error|sign-in-problem|admin\/login)$/;

void createInertiaApp({
    title: (title) => (title ? `${title} · Tender Match Engine` : 'Tender Match Engine'),
    layout: (name) => (BARE.includes(name) ? null : PLAIN.test(name) ? PlainLayout : name.startsWith('admin/') ? AdminLayout : AppLayout),
    strictMode: true,
    progress: { color: '#3F8F6C' },
});
