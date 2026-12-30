import React from 'react';
import { Formik, Form } from 'formik';
import { boolean, object, string } from 'yup';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import useFlash from '@/plugins/useFlash';
import FlashMessageRender from '@/components/FlashMessageRender';
import createServerBackup from '@/api/server/backups/createServerBackup';
import getServerBackups from '@/api/swr/getServerBackups';

export default function BackupForm() {
    const { data, mutate } = getServerBackups();
    const server = ServerContext.useStoreState(s => s.server.data!);
    const limit = server.featureLimits.backups;
    const [canLock] = usePermissions(['backup.delete']);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const key = 'backups:create';
    if (!data || !limit) return null;
    return <section className="hk-backup-form">
        <h2>Create Backup <small>{data.backupCount} / {limit} slots</small></h2>
        <FlashMessageRender byKey={key}/>
        {data.backupCount < limit && <Formik initialValues={{ name: '', ignored: '', isLocked: false }}
            validationSchema={object().shape({ name: string().max(191), ignored: string(), isLocked: boolean() })}
            onSubmit={async (values, helpers) => {
                clearFlashes(key);
                try {
                    await createServerBackup(server.uuid, { ...values, isLocked: canLock && values.isLocked });
                    helpers.resetForm();
                    await mutate();
                } catch (error) { clearAndAddHttpError({ key, error }); }
            }}>
            {({ values, handleChange, setFieldValue, isSubmitting }) => <Form>
                <label>Backup Name<input name="name" maxLength={191} placeholder="manual-snapshot-01" value={values.name} onChange={handleChange}/></label>
                {canLock && <label>Deletion Lock<select value={String(values.isLocked)}
                    onChange={e => setFieldValue('isLocked', e.currentTarget.value === 'true')}>
                    <option value="false">Unlocked</option><option value="true">Locked</option>
                </select></label>}
                <details><summary>Ignored files and directories</summary>
                    <textarea aria-label="Ignored files and directories" name="ignored" rows={4} placeholder="Leave blank to use .pteroignore" value={values.ignored} onChange={handleChange}/>
                </details>
                <button type="submit" disabled={isSubmitting}>{isSubmitting ? 'Starting…' : 'Start Backup'}</button>
            </Form>}
        </Formik>}
    </section>;
}
