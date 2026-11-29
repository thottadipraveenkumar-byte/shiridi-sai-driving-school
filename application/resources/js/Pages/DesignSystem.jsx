import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { ChevronDown, Info, Plus, ShieldAlert } from 'lucide-react';
import BrandMark from '../Components/BrandMark';
import PageHeader from '../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardBody,
    CardHeader,
    Checkbox,
    Dialog,
    Dropdown,
    EmptyState,
    ErrorState,
    Input,
    LoadingState,
    Pagination,
    RadioGroup,
    Select,
    Skeleton,
    Table,
    Tabs,
    Textarea,
    Tooltip,
    useToast,
} from '../Components/UI';

const SAMPLE_ROWS = [
    { id: 'REG-2026-001', student: 'Sample Learner A', component: 'Practical', duration: '45 min', status: 'Completed' },
    { id: 'REG-2026-002', student: 'Sample Learner B', component: 'Simulator', duration: '30 min', status: 'Pending' },
    { id: 'REG-2026-003', student: 'Sample Learner C', component: 'Theory', duration: '60 min', status: 'Expired' },
];

const STATUS_BADGE = {
    Completed: 'success',
    Pending: 'warning',
    Expired: 'danger',
};

export default function DesignSystem() {
    const { toast } = useToast();
    const [dialogOpen, setDialogOpen] = useState(false);
    const [loadingDemo, setLoadingDemo] = useState(false);
    const [tableState, setTableState] = useState('data');
    const [page, setPage] = useState(1);
    const [radioValue, setRadioValue] = useState('yes');
    const [checked, setChecked] = useState(true);

    const columns = [
        { key: 'id', label: 'Ref ID', numeric: true },
        { key: 'student', label: 'Learner' },
        { key: 'component', label: 'Component' },
        { key: 'duration', label: 'Duration', align: 'right' },
        {
            key: 'status',
            label: 'Status',
            render: (row) => (
                <Badge variant={STATUS_BADGE[row.status] || 'neutral'} dot>
                    {row.status}
                </Badge>
            ),
        },
    ];

    return (
        <>
            <Head title="Design System" />
            <div className="min-h-screen bg-[var(--color-canvas)]">
                <header className="border-b border-[var(--color-border)] bg-[var(--color-surface)]">
                    <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
                        <div className="flex items-center gap-3">
                            <BrandMark />
                            <Badge variant="warning">Dev / Test Only</Badge>
                        </div>
                        <nav aria-label="Role shell previews" className="flex flex-wrap items-center gap-2">
                            <Link href="/preview/admin">
                                <Button variant="outline" size="sm">Admin Shell</Button>
                            </Link>
                            <Link href="/preview/instructor">
                                <Button variant="outline" size="sm">Instructor Shell</Button>
                            </Link>
                            <Link href="/preview/student">
                                <Button variant="outline" size="sm">Student Shell</Button>
                            </Link>
                        </nav>
                    </div>
                </header>

                <main className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-8">
                    <PageHeader
                        title="Clearway Design System"
                        subtitle="Reusable accessible UI components and visual tokens for Sri Shiridi Sai Driving School (Milestone 1)."
                        breadcrumbs={[{ label: 'Foundation', href: '/' }, { label: 'Design System' }]}
                        actions={
                            <Button onClick={() => setDialogOpen(true)}>
                                <Plus className="h-4 w-4" aria-hidden="true" />
                                Open Dialog
                            </Button>
                        }
                    />

                    {/* Buttons, Badges & Tooltips */}
                    <Card>
                        <CardHeader title="Buttons, Badges & Overlays" description="Interactive triggers, semantic badges, dropdowns, and toast notifications." />
                        <CardBody className="space-y-6">
                            <div className="flex flex-wrap items-center gap-2.5">
                                <Button variant="primary">Primary</Button>
                                <Button variant="secondary">Secondary</Button>
                                <Button variant="outline">Outline</Button>
                                <Button variant="ghost">Ghost</Button>
                                <Button variant="danger">Danger</Button>
                                <Button
                                    variant="outline"
                                    loading={loadingDemo}
                                    onClick={() => {
                                        setLoadingDemo(true);
                                        setTimeout(() => setLoadingDemo(false), 900);
                                    }}
                                >
                                    {loadingDemo ? 'Saving…' : 'Test Loading'}
                                </Button>
                                <Button disabled>Disabled</Button>
                            </div>

                            <div className="flex flex-wrap items-center gap-2.5">
                                <Badge variant="neutral">Neutral</Badge>
                                <Badge variant="success" dot>Completed</Badge>
                                <Badge variant="warning" dot>Pending</Badge>
                                <Badge variant="danger" dot>Expired – Incomplete</Badge>
                                <Badge variant="info" dot>Scheduled</Badge>
                            </div>

                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        toast({
                                            title: 'Saved successfully',
                                            description: 'Toast notifications support aria-live polite updates.',
                                            variant: 'success',
                                        })
                                    }
                                >
                                    Trigger Success Toast
                                </Button>
                                <Dropdown
                                    align="left"
                                    items={[
                                        { label: 'View Details', onClick: () => toast({ title: 'Selected View Details', variant: 'info' }) },
                                        { label: 'Export PDF', onClick: () => toast({ title: 'Selected Export PDF', variant: 'info' }) },
                                        { divider: true },
                                        { label: 'Archive Record', danger: true, onClick: () => toast({ title: 'Selected Archive', variant: 'warning' }) },
                                    ]}
                                    trigger={({ open }) => (
                                        <Button variant="outline" size="sm" aria-expanded={open} aria-haspopup="menu">
                                            Dropdown Menu
                                            <ChevronDown className="h-3.5 w-3.5" aria-hidden="true" />
                                        </Button>
                                    )}
                                />
                                <Tooltip content="30 calendar days from first verified attended lesson">
                                    <Button variant="ghost" size="sm">
                                        <Info className="h-4 w-4" aria-hidden="true" />
                                        Hover / Focus Tooltip
                                    </Button>
                                </Tooltip>
                            </div>
                        </CardBody>
                    </Card>

                    {/* Form Controls & Validation */}
                    <Card>
                        <CardHeader title="Form Controls & Validation States" description="Accessible labels, hints, error alerts, and disabled states." />
                        <CardBody>
                            <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                                <Input label="Full Name" required placeholder="Enter full name" hint="Matches official ID document." />
                                <Input label="Phone Number" error="Enter a valid 10-digit mobile number." defaultValue="98765" />
                                <Select
                                    label="Vehicle Transmission"
                                    placeholder="Select transmission"
                                    defaultValue="manual"
                                    options={[
                                        { value: 'manual', label: 'Manual (LMV)' },
                                        { value: 'automatic', label: 'Automatic (LMV)' },
                                    ]}
                                />
                                <Input label="Disabled Field" disabled defaultValue="Read-only / Locked" />
                                <Textarea label="Notes" placeholder="Optional remarks…" className="md:col-span-1" />
                                <div className="space-y-4">
                                    <RadioGroup
                                        name="sim-demo"
                                        label="Simulator Included"
                                        value={radioValue}
                                        onChange={setRadioValue}
                                        options={[
                                            { value: 'yes', label: 'Yes — Simulator required' },
                                            { value: 'no', label: 'No — Not Applicable' },
                                        ]}
                                    />
                                    <Checkbox
                                        label="Confirm terms"
                                        description="Checkbox control with accessible description."
                                        checked={checked}
                                        onChange={(e) => setChecked(e.target.checked)}
                                    />
                                </div>
                            </div>
                        </CardBody>
                    </Card>

                    {/* Alerts & Tabs */}
                    <Card>
                        <CardHeader title="Alerts & Tabs" description="Keyboard-navigable tabs and inline status alerts." />
                        <CardBody className="space-y-5">
                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                <Alert variant="info" title="Asia/Kolkata Timezone">All schedules and invoices use IST.</Alert>
                                <Alert variant="success" title="Validation Passed">All requirements verified.</Alert>
                                <Alert variant="warning" title="Expiring Soon">3 calendar days remaining.</Alert>
                                <Alert variant="danger" title="Action Blocked">Cannot schedule beyond expiry.</Alert>
                            </div>

                            <Tabs
                                tabs={[
                                    { id: 'overview', label: 'Overview', badge: 3, content: <p className="text-sm text-[var(--color-ink-secondary)]">Overview tab panel content. Use Left/Right arrow keys to switch tabs.</p> },
                                    { id: 'history', label: 'Audit History', content: <p className="text-sm text-[var(--color-ink-secondary)]">Append-only audit trail panel placeholder.</p> },
                                    { id: 'disabled', label: 'Disabled', disabled: true, content: null },
                                ]}
                            />
                        </CardBody>
                    </Card>

                    {/* Table & States */}
                    <Card>
                        <CardHeader
                            title="Table, Pagination & Async States"
                            description="Switch states to inspect table, skeleton loading, empty, and error views."
                            action={
                                <div className="flex flex-wrap gap-1.5">
                                    {['data', 'loading', 'empty', 'error'].map((mode) => (
                                        <Button
                                            key={mode}
                                            size="sm"
                                            variant={tableState === mode ? 'primary' : 'outline'}
                                            onClick={() => setTableState(mode)}
                                        >
                                            {mode.charAt(0).toUpperCase() + mode.slice(1)}
                                        </Button>
                                    ))}
                                </div>
                            }
                        />
                        {tableState === 'error' ? (
                            <ErrorState onRetry={() => setTableState('data')} />
                        ) : (
                            <Table
                                columns={columns}
                                rows={tableState === 'empty' ? [] : SAMPLE_ROWS}
                                loading={tableState === 'loading'}
                                caption="Sample design system table"
                            />
                        )}
                        <div className="border-t border-[var(--color-border)] px-5 py-3">
                            <Pagination currentPage={page} totalPages={5} totalItems={48} onPageChange={setPage} />
                        </div>
                    </Card>

                    {/* Skeleton & Loading State Preview */}
                    <Card>
                        <CardHeader title="Skeleton & Loading Indicators" />
                        <CardBody className="grid grid-cols-1 gap-6 md:grid-cols-2">
                            <div className="space-y-3">
                                <Skeleton className="h-5 w-1/3" />
                                <Skeleton className="h-4 w-full" />
                                <Skeleton className="h-4 w-5/6" />
                            </div>
                            <LoadingState title="Loading preview…" description="Standard centered loading indicator." />
                        </CardBody>
                    </Card>
                </main>
            </div>

            <Dialog
                open={dialogOpen}
                onClose={() => setDialogOpen(false)}
                title="Sample Confirmation Dialog"
                description="Accessible modal dialog with Escape-to-close and focus restoration."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setDialogOpen(false)}>
                            Cancel
                        </Button>
                        <Button
                            variant="primary"
                            size="sm"
                            onClick={() => {
                                setDialogOpen(false);
                                toast({ title: 'Dialog confirmed', variant: 'success' });
                            }}
                        >
                            Confirm
                        </Button>
                    </>
                }
            >
                <div className="flex items-start gap-3">
                    <ShieldAlert className="mt-0.5 h-5 w-5 text-[var(--color-accent)] shrink-0" aria-hidden="true" />
                    <p className="text-sm text-[var(--color-ink-secondary)]">
                        Irreversible operational actions will use this dialog pattern in later milestones.
                    </p>
                </div>
            </Dialog>
        </>
    );
}
