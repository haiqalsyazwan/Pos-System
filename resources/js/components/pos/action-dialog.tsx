import { useForm } from '@inertiajs/react';
import { FormErrors, Modal } from './ui';

export default function ActionDialog({
    action,
    close,
    title,
    description,
    button,
    method = 'post',
    reason = false,
    danger = false,
}: {
    action: string;
    close: () => void;
    title: string;
    description: string;
    button: string;
    method?: 'post' | 'delete';
    reason?: boolean;
    danger?: boolean;
}) {
    const form = useForm({ reason: '' });

    return (
        <Modal open close={close} title={title} description={description}>
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form[method](action, {
                        preserveScroll: true,
                        onSuccess: close,
                    });
                }}
            >
                {reason && (
                    <label>
                        Reason
                        <textarea
                            required
                            maxLength={500}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                        />
                    </label>
                )}
                <FormErrors errors={form.errors} />
                <div className="pos-form-footer">
                    <button
                        type="button"
                        className="pos-button"
                        onClick={close}
                    >
                        Go back
                    </button>
                    <button
                        className={`pos-button ${danger ? 'pos-danger' : 'pos-primary'}`}
                        disabled={form.processing}
                    >
                        {button}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
