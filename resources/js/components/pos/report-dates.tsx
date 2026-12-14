import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FormErrors, usePos } from './ui';

export default function ReportDates({
    path,
    from,
    to,
}: {
    path: string;
    from: string;
    to: string;
}) {
    const { errors } = usePos();
    const [range, setRange] = useState({ from, to });

    return (
        <section className="pos-surface pos-detail-card">
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    router.get(path, range, {
                        preserveState: true,
                    });
                }}
            >
                <div className="pos-field-grid">
                    <label>
                        From
                        <input
                            required
                            type="date"
                            value={range.from}
                            onChange={(event) =>
                                setRange({
                                    ...range,
                                    from: event.target.value,
                                })
                            }
                        />
                    </label>
                    <label>
                        To
                        <input
                            required
                            type="date"
                            value={range.to}
                            onChange={(event) =>
                                setRange({
                                    ...range,
                                    to: event.target.value,
                                })
                            }
                        />
                    </label>
                </div>
                <FormErrors errors={errors} />
                <div>
                    <button className="pos-button pos-primary">
                        Apply dates
                    </button>
                </div>
            </form>
        </section>
    );
}
