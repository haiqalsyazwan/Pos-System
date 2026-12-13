import { Head, useForm } from '@inertiajs/react';
import { LockKeyhole, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ActionDialog from '@/components/pos/action-dialog';
import type { Choice, PageData } from '@/components/pos/types';
import {
    Empty,
    FormErrors,
    Modal,
    PageHeading,
    Pagination,
    Table,
    usePos,
} from '@/components/pos/ui';

type Role = Choice & { users_count?: number; permissions?: Choice[] };
type Staff = Choice & { email: string; roles: Role[] };
type Props = {
    tab: 'users' | 'roles';
    users?: PageData<Staff>;
    roles: Role[];
    permissions?: string[];
    systemRoles?: string[];
};

function StaffEditor({
    item,
    roles,
    close,
}: {
    item: Staff | null;
    roles: Role[];
    close: () => void;
}) {
    const form = useForm({
        name: item?.name ?? '',
        email: item?.email ?? '',
        password: '',
        role_id: item?.roles[0]?.id.toString() ?? '',
    });

    return (
        <Modal
            open
            title={item ? 'Edit staff account' : 'Add staff account'}
            close={close}
            description={
                item
                    ? undefined
                    : 'Staff can sign in immediately with the password you set.'
            }
        >
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (item) {
                        form.put(`/staff/users/${item.id}`, {
                            onSuccess: close,
                        });
                    } else {
                        form.post('/staff/users', { onSuccess: close });
                    }
                }}
            >
                <label>
                    Name
                    <input
                        required
                        maxLength={160}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </label>
                <label>
                    Email
                    <input
                        required
                        type="email"
                        maxLength={255}
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                    />
                </label>
                <label>
                    {item ? 'New password (optional)' : 'Password'}
                    <input
                        required={!item}
                        type="password"
                        autoComplete="new-password"
                        minLength={12}
                        maxLength={128}
                        value={form.data.password}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                    />
                </label>
                <label>
                    Role
                    <select
                        required
                        value={form.data.role_id}
                        onChange={(event) =>
                            form.setData('role_id', event.target.value)
                        }
                    >
                        <option value="">Select role</option>
                        {roles.map((role) => (
                            <option value={role.id} key={role.id}>
                                {role.name}
                            </option>
                        ))}
                    </select>
                </label>
                <FormErrors errors={form.errors} />
                <div className="pos-form-footer">
                    <button
                        type="button"
                        className="pos-button"
                        onClick={close}
                    >
                        Cancel
                    </button>
                    <button
                        className="pos-button pos-primary"
                        disabled={form.processing}
                    >
                        Save account
                    </button>
                </div>
            </form>
        </Modal>
    );
}

function RoleEditor({
    item,
    permissions,
    close,
}: {
    item: Role | null;
    permissions: string[];
    close: () => void;
}) {
    const form = useForm({
        name: item?.name ?? '',
        permissions:
            item?.permissions?.map((permission) => permission.name) ?? [],
    });

    return (
        <Modal
            open
            title={item ? 'Edit custom role' : 'Add custom role'}
            close={close}
        >
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (item) {
                        form.put(`/staff/roles/${item.id}`, {
                            onSuccess: close,
                        });
                    } else {
                        form.post('/staff/roles', { onSuccess: close });
                    }
                }}
            >
                <label>
                    Role name
                    <input
                        required
                        maxLength={80}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </label>
                <fieldset className="pos-permissions">
                    <legend>Permissions</legend>
                    {permissions.map((permission) => (
                        <label className="pos-check-label" key={permission}>
                            <input
                                type="checkbox"
                                checked={form.data.permissions.includes(
                                    permission,
                                )}
                                onChange={(event) =>
                                    form.setData(
                                        'permissions',
                                        event.target.checked
                                            ? [
                                                  ...form.data.permissions,
                                                  permission,
                                              ]
                                            : form.data.permissions.filter(
                                                  (value) =>
                                                      value !== permission,
                                              ),
                                    )
                                }
                            />
                            {permission}
                        </label>
                    ))}
                </fieldset>
                <FormErrors errors={form.errors} />
                <div className="pos-form-footer">
                    <button
                        type="button"
                        className="pos-button"
                        onClick={close}
                    >
                        Cancel
                    </button>
                    <button
                        className="pos-button pos-primary"
                        disabled={form.processing}
                    >
                        Save role
                    </button>
                </div>
            </form>
        </Modal>
    );
}

export default function StaffPage({
    tab,
    users,
    roles,
    permissions = [],
    systemRoles = [],
}: Props) {
    const { can, auth } = usePos();
    const [staff, setStaff] = useState<Staff | null | undefined>(undefined);
    const [role, setRole] = useState<Role | null | undefined>(undefined);
    const [deleting, setDeleting] = useState<Choice | null>(null);
    const isRoles = tab === 'roles';

    return (
        <>
            <Head title={isRoles ? 'Roles' : 'Staff'} />
            <div className="pos-content">
                {isRoles ? (
                    <PageHeading
                        title="Roles and permissions"
                        description="Review staff access and configure custom roles."
                        action={
                            can('create roles') &&
                            can('manage permissions') && (
                                <button
                                    className="pos-button pos-primary"
                                    type="button"
                                    onClick={() => setRole(null)}
                                >
                                    <Plus size={16} /> Add role
                                </button>
                            )
                        }
                    />
                ) : (
                    <PageHeading
                        title="Staff"
                        description="Create staff accounts and assign access to the point of sale."
                        action={
                            can('create users') && (
                                <button
                                    className="pos-button pos-primary"
                                    type="button"
                                    onClick={() => setStaff(null)}
                                >
                                    <Plus size={16} /> Add staff
                                </button>
                            )
                        }
                    />
                )}
                <section className="pos-surface">
                    {isRoles ? (
                        <Table
                            headers={[
                                'Role',
                                'Staff accounts',
                                'Permissions',
                                '',
                            ]}
                        >
                            {roles.map((entry) => (
                                <tr key={entry.id}>
                                    <td>
                                        <strong>{entry.name}</strong>
                                        {systemRoles.includes(entry.name) && (
                                            <small>Built-in role</small>
                                        )}
                                    </td>
                                    <td>{entry.users_count ?? 0}</td>
                                    <td>
                                        <details>
                                            <summary>
                                                {entry.permissions?.length ?? 0}{' '}
                                                permissions
                                            </summary>
                                            <p className="max-w-lg py-2 whitespace-normal">
                                                {entry.permissions
                                                    ?.map(
                                                        (permission) =>
                                                            permission.name,
                                                    )
                                                    .join(', ')}
                                            </p>
                                        </details>
                                    </td>
                                    <td>
                                        <div className="pos-table-actions">
                                            {systemRoles.includes(
                                                entry.name,
                                            ) ? (
                                                <span
                                                    className="pos-icon-button"
                                                    aria-label="Protected built-in role"
                                                >
                                                    <LockKeyhole size={14} />
                                                </span>
                                            ) : (
                                                <>
                                                    {can('edit roles') &&
                                                        can(
                                                            'manage permissions',
                                                        ) && (
                                                            <button
                                                                type="button"
                                                                className="pos-icon-button"
                                                                aria-label={`Edit ${entry.name}`}
                                                                onClick={() =>
                                                                    setRole(
                                                                        entry,
                                                                    )
                                                                }
                                                            >
                                                                <Pencil
                                                                    size={15}
                                                                />
                                                            </button>
                                                        )}
                                                    {can('delete roles') && (
                                                        <button
                                                            type="button"
                                                            className="pos-icon-button pos-danger"
                                                            aria-label={`Delete ${entry.name}`}
                                                            onClick={() =>
                                                                setDeleting(
                                                                    entry,
                                                                )
                                                            }
                                                        >
                                                            <Trash2 size={15} />
                                                        </button>
                                                    )}
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    ) : users?.data.length ? (
                        <Table headers={['Name', 'Email', 'Role', '']}>
                            {users.data.map((entry) => (
                                <tr key={entry.id}>
                                    <td>
                                        <strong>{entry.name}</strong>
                                    </td>
                                    <td>{entry.email}</td>
                                    <td>
                                        {entry.roles
                                            .map((item) => item.name)
                                            .join(', ') || 'Unassigned'}
                                    </td>
                                    <td>
                                        <div className="pos-table-actions">
                                            {can('edit users') && (
                                                <button
                                                    type="button"
                                                    className="pos-icon-button"
                                                    aria-label={`Edit ${entry.name}`}
                                                    onClick={() =>
                                                        setStaff(entry)
                                                    }
                                                >
                                                    <Pencil size={15} />
                                                </button>
                                            )}
                                            {can('delete users') &&
                                                entry.id !== auth.user?.id && (
                                                    <button
                                                        type="button"
                                                        className="pos-icon-button pos-danger"
                                                        aria-label={`Delete ${entry.name}`}
                                                        onClick={() =>
                                                            setDeleting(entry)
                                                        }
                                                    >
                                                        <Trash2 size={15} />
                                                    </button>
                                                )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    ) : (
                        <Empty title="No staff accounts" />
                    )}
                    {users && <Pagination data={users} />}
                </section>
            </div>
            {staff !== undefined && (
                <StaffEditor
                    item={staff}
                    roles={roles}
                    close={() => setStaff(undefined)}
                />
            )}
            {role !== undefined && (
                <RoleEditor
                    item={role}
                    permissions={permissions}
                    close={() => setRole(undefined)}
                />
            )}
            {deleting && (
                <ActionDialog
                    action={`/staff/${tab}/${deleting.id}`}
                    close={() => setDeleting(null)}
                    title={
                        isRoles
                            ? 'Delete custom role?'
                            : 'Delete staff account?'
                    }
                    description={`This removes ${deleting.name} from the workspace.`}
                    button="Delete"
                    method="delete"
                    danger
                />
            )}
        </>
    );
}
