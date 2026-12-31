<?php

// Prepare all edits before install.php writes anything. Exact matches avoid patching incompatible sources.
function hurakanEdit(string $path, array $edits): void
{
    global $root, $changes;
    $file = 'resources/scripts/' . $path;
    $source = readSource("$root/$file");
    $body = str_replace("\r\n", "\n", $source);
    if ($path === 'components/elements/PageContentBlock.tsx') {
        $body = str_replace('<br />&copy; 2026 Hurakan. All rights reserved.', '', $body);
    }
    if ($path === 'components/dashboard/DashboardContainer.tsx' && str_contains($body, 'className="hk-dashboard-title"')) {
        $body = str_replace(['<h1>Servers</h1>', 'placeholder="Search servers"', 'Select a server to open its console.'], [
            '<div><h1>Your Servers</h1><p>Select a server to open its console, or use the action menu on each card.</p></div>',
            'placeholder="Search name, node, or IP..."',
            'Select a server to open its console, or use the action menu on each card.',
        ], $body);
    }
    // Upgrade the inline toolbar from earlier Hurakan installations.
    if ($path === 'components/server/console/Console.tsx' && str_contains($body, '<div className="hk-terminal-bar">')) {
        $legacy = <<<'TSX'
<div className="hk-terminal-bar">
                <span><HurakanIcon name="console"/>Console</span><ConsoleTools terminal={terminal}/>
                <button type="button" title="Clear" aria-label="Clear" onClick={() => terminal.clear()}><HurakanIcon name="trash"/></button>
                <button type="button" onClick={() => {
                    const buffer = terminal.buffer.active;
                    const lines = Array.from({ length: buffer.length }, (_, i) => buffer.getLine(i)?.translateToString(true) || '');
                    const link = document.createElement('a');
                    link.href = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/plain' }));
                    link.download = serverId + '-console.txt';
                    link.click();
                    window.setTimeout(() => URL.revokeObjectURL(link.href), 1000);
                }} title="Download" aria-label="Download"><HurakanIcon name="save"/></button>
            </div>
TSX;
        if (!str_contains($body, $legacy)) {
            throw new RuntimeException('Unexpected custom console toolbar');
        }
        $body = str_replace([$legacy . "\n            ", "import HurakanIcon from '@/components/hurakan/Icon';\n"], '', $body);
    }
    foreach ($edits as $edit) {
        [$before, $after] = $edit;
        if (str_contains($body, $after) || (isset($edit[2]) && str_contains($body, $edit[2]))) continue;
        // Some components have multiple previously shipped implementations.
        if (is_array($before)) {
            $matches = array_filter($before, static fn ($variant) => str_contains($body, $variant));
            if (count($matches) !== 1) throw new RuntimeException("Unsupported Panel source in $path");
            $before = reset($matches);
        }
        if (substr_count($body, $before) !== 1) {
            throw new RuntimeException("Unsupported Panel source in $path near: " . substr($before, 0, 60));
        }
        $body = str_replace($before, $after, $body);
    }
    $changes[$file] = str_contains($source, "\r\n") ? str_replace("\n", "\r\n", $body) : $body;
}

$changes['public/themes/hurakan/icons.svg'] = readSource(__DIR__ . '/icons.svg');
$changes['public/themes/hurakan/material-icons.svg'] = readSource(__DIR__ . '/material-icons.svg');
$changes['public/themes/hurakan/Material-Icon-Theme-MIT.txt'] = readSource(__DIR__ . '/../licenses/Material-Icon-Theme-MIT.txt');
$changes['resources/scripts/components/hurakan/materialIcons.ts'] = readSource(__DIR__ . '/materialIcons.ts');
$changes['public/themes/hurakan/terminal-horizon.svg'] = readSource(__DIR__ . '/terminal-horizon.svg');
$changes['public/themes/hurakan/avatar.svg'] = readSource(__DIR__ . '/avatar.svg');
$changes['resources/scripts/components/hurakan/serverSubtitle.ts'] = readSource(__DIR__ . '/serverSubtitle.ts');
$changes['resources/scripts/components/hurakan/preferences.ts'] = readSource(__DIR__ . '/preferences.ts');
// Webpack 5 no longer polyfills Node's path. Match the Panel's own file manager.
$usePathe = str_contains(readSource("$root/resources/scripts/components/server/files/FileObjectRow.tsx"), "from 'pathe'");
foreach (['Navigation', 'ServerCard', 'Workspace', 'EditorTools', 'Devices', 'ResourceStrip', 'ConsoleTools', 'Icon', 'FileIcon', 'FileBrowser', 'ImagePreview', 'FileMenu', 'BackupForm', 'Endpoint'] as $component) {
    $tsx = readSource(__DIR__ . "/$component.tsx");
    $changes["resources/scripts/components/hurakan/$component.tsx"] = $usePathe
        ? str_replace("from 'path'", "from 'pathe'", $tsx)
        : $tsx;
}
$changes['public/themes/hurakan/src/css/client.css'] = implode("\n", [
    readSource(__DIR__ . '/../src/css/console.css'),
    readSource(__DIR__ . '/client.css'),
    readSource(__DIR__ . '/menus.css'),
    readSource(__DIR__ . '/palette.css'),
]);

hurakanEdit('components/NavigationBar.tsx', [
    ["import * as React", "import { preferences } from '@/components/hurakan/preferences';\nimport * as React"],
    ["import SearchContainer from '@/components/dashboard/search/SearchContainer';", "import HurakanIcon from '@/components/hurakan/Icon';"],
    ['<SearchContainer />', '{/* Server search lives in the navigation drawer. */}'],
    ['{/* Server search lives in the navigation drawer. */}', <<<'TSX'
{/* Server search lives in the navigation drawer. */}
                    {preferences.notifications === '1' && <button type="button" data-hk-notices="" aria-label="Notifications" aria-haspopup="dialog">
                        <HurakanIcon name="bell"/>
                    </button>}
TSX],
    ['const rootAdmin = useStoreState', "const username = useStoreState((state: ApplicationStore) => state.user.data!.username);\n    const rootAdmin = useStoreState"],
    [<<<'TSX'
                                <Avatar.User />
                            </span>
TSX, <<<'TSX'
                                <Avatar.User />
                            </span>
                            <span className="hk-user-name">{username}</span>
TSX, 'className="hk-user-name"'],
    ["import Avatar from '@/components/Avatar';", '// The header uses the shared Hurakan portrait.'],
    ['<Avatar.User />', '<img src="/themes/hurakan/avatar.svg" alt="" width="28" height="28" />'],
    ['<FontAwesomeIcon icon={faCogs} />', '<HurakanIcon name="cogs"/>'],
    ['<FontAwesomeIcon icon={faSignOutAlt} />', '<HurakanIcon name="logout"/>'],
]);
hurakanEdit('components/dashboard/search/SearchContainer.tsx', [
    ["<div className={'navigation-link'} onClick={() => setVisible(true)}>", '<button type="button" className="hk-nav-search" title="Search" onClick={() => setVisible(true)}>'],
    ["<FontAwesomeIcon icon={faSearch} />\n                </div>", "<FontAwesomeIcon icon={faSearch} /><span>Search</span>\n                </button>"],
]);
hurakanEdit('components/dashboard/DashboardContainer.tsx', [
    ["@/components/dashboard/ServerRow", "@/components/hurakan/ServerCard"],
    ['const { search } = useLocation();', <<<'TSX'
const { search } = useLocation();
    const [filter, setFilter] = useState('');
    const [query, setQuery] = useState('');
    useEffect(() => {
        if (filter.trim() === query) return;
        const timer = window.setTimeout(() => { setPage(1); setQuery(filter.trim()); }, 350);
        return () => window.clearTimeout(timer);
    }, [filter, query]);
TSX],
    ["showOnlyAdmin && rootAdmin, page]", "showOnlyAdmin && rootAdmin, page, query]"],
    ['getServers({ page, type:', 'getServers({ page, query: query || undefined, type:'],
    ['{rootAdmin && (', <<<'TSX'
<div className="hk-dashboard-title">
                <div><h1>Your Servers</h1><p>Select a server to open its console, or use the action menu on each card.</p></div>
                <input type="search" value={filter} placeholder="Search name, node, or IP..." aria-label="Search servers"
                    onChange={e => setFilter(e.currentTarget.value)} />
            </div>
            {rootAdmin && (
TSX],
    ['items.map((server, index) => (', 'items.map((server) => ('],
    ['<ServerRow key={server.uuid} server={server} css={index > 0 ? tw`mt-2` : undefined} />',
     '<ServerRow key={server.uuid} server={server} />'],
]);

hurakanEdit('routers/DashboardRouter.tsx', [
    ["import SubNavigation from '@/components/elements/SubNavigation';", "import Navigation from '@/components/hurakan/Navigation';"],
    ["<NavigationBar />", "<NavigationBar />\n            <Navigation>"],
    ['<SubNavigation>', '<section className="hk-account-links">'],
    ['</SubNavigation>', '</section>'],
    ['<TransitionRouter>', "</Navigation>\n            <TransitionRouter>"],
]);

hurakanEdit('routers/ServerRouter.tsx', [
    ["import SubNavigation from '@/components/elements/SubNavigation';", "import Navigation from '@/components/hurakan/Navigation';"],
    ['<SubNavigation>', '<Navigation server={match.url}>'],
    ['</SubNavigation>', '</Navigation>'],
]);

hurakanEdit('components/elements/PageContentBlock.tsx', [
    ['className={className}', 'className={"hk-page " + (className || "")}'],
    [[<<<'TSX'
<p css={tw`text-center text-neutral-500 text-xs`}>
                        <a
                            rel={'noopener nofollow noreferrer'}
                            href={'https://pterodactyl.io'}
                            target={'_blank'}
                            css={tw`no-underline text-neutral-500 hover:text-neutral-300`}
                        >
                            Pterodactyl&reg;
                        </a>
                        &nbsp;&copy; 2015 - {new Date().getFullYear()}
                    </p>
TSX, <<<'TSX'
<footer className="hk-footer">
                        &copy; 2026 <a href="https://github.com/hurakan-dev" target="_blank" rel="noopener">Hurakan</a>. All rights reserved.
                    </footer>
TSX], <<<'TSX'
<footer className="hk-footer">
                        &copy; {new Date().getFullYear()} <a href="https://github.com/hurakan-dev" target="_blank" rel="noopener">Hurakan</a>
                    </footer>
TSX],
]);

hurakanEdit('components/server/console/ServerConsoleContainer.tsx', [
    ["import { Alert }", "import serverSubtitle from '@/components/hurakan/serverSubtitle';\nimport { Alert }"],
    ["import ServerDetailsBlock from '@/components/server/console/ServerDetailsBlock';", "import ResourceStrip from '@/components/hurakan/ResourceStrip';"],
    ["<ServerDetailsBlock className={'col-span-4 lg:col-span-1 order-last lg:order-none'} />", '<ResourceStrip/>'],
    ["<div className={'grid grid-cols-1 md:grid-cols-3 gap-2 sm:gap-4'}>", <<<'TSX'
<details className="hk-detail-graphs">
                <summary>Resource history</summary>
                <div className={'grid grid-cols-1 md:grid-cols-3 gap-2 sm:gap-4'}>
TSX],
    ["<Features enabled={eggFeatures} />", "</details>\n            <Features enabled={eggFeatures} />"],
    ["const name = ServerContext", <<<'TSX'
const connected = ServerContext.useStoreState(state => state.socket.connected);
    const status = ServerContext.useStoreState(state => state.status.value);
    const node = ServerContext.useStoreState(state => state.server.data!.node);
    const name = ServerContext
TSX],
    ["<ServerContentBlock title={'Console'}>", "<ServerContentBlock title={'Console'} className=\"hk-live\">"],
    ["className={'hidden sm:block sm:col-span-2 lg:col-span-3 pr-4'}", 'className="hk-live-name col-span-4 sm:col-span-2 lg:col-span-3"'],
    [['{name}</h1>', "{name}\n                    </h1>"], <<<'TSX'
{name}</h1>
                    <div className="hk-connection">
                        <Can action="websocket.connect">
                            <span data-power={connected ? status || 'unknown' : 'disconnected'}>{connected ? status || 'Connected' : 'Disconnected'}</span>
                        </Can>
                    </div>
TSX, '<div className="hk-connection">'],
    ['data-connected={connected}', "data-power={connected ? status || 'unknown' : 'disconnected'}"],
    ['<div className="hk-connection">{node}', '<div className="hk-connection">', '<div className="hk-connection">' . "\n"],
    ['{description}</p>', '{serverSubtitle(node, description)}</p>'],
]);

hurakanEdit('components/elements/ServerContentBlock.tsx', [
    ['interface Props extends PageContentBlockProps', <<<'TSX'
const subtitles: Record<string, string> = {
    Schedules: 'Cron tasks for console commands, backups, and power actions.',
    Users: 'People who can access this server, with their permission count.',
    Backups: 'Create, download and restore server backups.',
    Network: 'Port allocations assigned to this server.',
    'Startup Settings': 'Editing variables updates the startup command live.',
    Settings: 'SFTP details, server name, and reinstall.',
    'Activity Log': 'Recent actions on this server.',
};
interface Props extends PageContentBlockProps
TSX],
    ['{children}', <<<'TSX'
{title !== 'Console' && <header className="hk-page-heading"><small>{name}</small><h1>{title}</h1></header>}
            {children}
TSX, '<header className="hk-page-heading">'],
    ['<small>{name}</small><h1>{title}</h1>', <<<'TSX'
<h1>{title === 'Startup Settings' ? 'Startup' : title}</h1><small>{subtitles[title] || name}</small>
TSX],
]);
hurakanEdit('components/server/settings/SettingsContainer.tsx', [
    ['<Button.Text variant={Button.Variants.Secondary}>Launch SFTP</Button.Text>', '<span className="hk-launch">Launch SFTP</span>'],
    ['<a href={`sftp://', <<<'TSX'
<CopyOnClick text={`sftp://${username}.${id}@${ip(sftp.ip)}:${sftp.port}`}>
                                        <button className="hk-copy" type="button">Copy SFTP</button>
                                    </CopyOnClick>
                                    <a href={`sftp://
TSX],
    ["<code css={tw`font-mono bg-neutral-900 rounded py-1 px-2`}>{uuid}</code>", <<<'TSX'
<code className="hk-uuid">{uuid}</code><button type="button" className="hk-copy">Copy UUID</button>
TSX],
]);
hurakanEdit('routers/routes.ts', [
    ["import AccountOverviewContainer from", "import AccountDevices from '@/components/hurakan/Devices';\nimport AccountOverviewContainer from"],
    ["component: AccountOverviewContainer,\n            exact: true,", "component: AccountOverviewContainer,\n            exact: true,\n        },\n        {\n            path: '/devices',\n            name: 'Devices',\n            component: AccountDevices,"],
    ["@/components/server/files/FileEditContainer", "@/components/hurakan/Workspace"],
]);
hurakanEdit('components/elements/CodemirrorEditor.tsx', [
    ['const findModeByFilename =', 'export const findModeByFilename ='],
]);

$changes['resources/scripts/components/auth/LoginFormContainer.tsx'] = readSource(__DIR__ . '/LoginFormContainer.tsx');
hurakanEdit('components/Avatar.tsx', [
    ["['#FFAD08', '#EDD75A', '#73B06F', '#0C8F8F', '#587291']", "['#131729', '#7c8cff', '#eef0f8', '#9ba8ff', '#293255']"],
]);
hurakanEdit('components/elements/Button.tsx', [
    ['<ButtonStyle {...props}>', '<ButtonStyle data-hk-tone={props.color || "primary"} data-hk-secondary={!!props.isSecondary} {...props}>'],
]);
hurakanEdit('components/elements/button/Button.tsx', [
    ['<button', <<<'TSX'
<button
                data-hk-tone={className?.split(' ').includes(styles.danger) ? 'red' : 'primary'}
                data-hk-secondary={variant === Options.Variant.Secondary || !!className?.split(' ').includes(styles.text)}
TSX],
]);
hurakanEdit('components/elements/Modal.tsx', [
    ['css={tw`bg-neutral-800 p-3 sm:p-4 md:p-6 rounded shadow-md overflow-y-scroll transition-all duration-150`}',
     'className="hk-modal" css={tw`bg-neutral-800 p-3 sm:p-4 md:p-6 rounded shadow-md overflow-y-scroll transition-all duration-150`}'],
]);
hurakanEdit('components/elements/dialog/Dialog.tsx', [
    ['className={styles.panel}', 'className={styles.panel + " hk-modal"}'],
]);
hurakanEdit('components/server/databases/DatabaseRow.tsx', [
    ['<FontAwesomeIcon icon={faEye} fixedWidth />', '<FontAwesomeIcon icon={faEye} fixedWidth /> Details'],
    ['<FontAwesomeIcon icon={faTrashAlt} fixedWidth />', '<FontAwesomeIcon icon={faTrashAlt} fixedWidth /> Delete'],
]);
hurakanEdit('components/server/files/FileManagerContainer.tsx', [
    ["import ErrorBoundary from", "import FileBrowser from '@/components/hurakan/FileBrowser';\nimport ErrorBoundary from"],
    ['<ErrorBoundary>', '<FileBrowser files={files}><ErrorBoundary>'],
    ['</ServerContentBlock>', '</FileBrowser></ServerContentBlock>'],
    ["<div>\n                                {files.length", "<div className=\"hk-file-rows\">\n                                {files.length"],
]);
hurakanEdit('components/server/ServerActivityLogContainer.tsx', [
    ['const { hash } = useLocationHash();', "const { hash } = useLocationHash();\n    const [query, setQuery] = useState('');"],
    ["<FlashMessageRender byKey={'server:activity'} />", <<<'TSX'
<FlashMessageRender byKey={'server:activity'} />
            <input className="hk-event-search" type="search" aria-label="Filter events on this page"
                placeholder="Filter events (power, file, admin)..." value={query}
                onChange={event => setQuery(event.currentTarget.value)} />
TSX],
    ['{data?.items.map((activity) => (', <<<'TSX'
{data?.items.filter(activity => [activity.event, activity.description, activity.ip]
                        .some(field => field?.toLowerCase().includes(query.trim().toLowerCase())))
                        .map((activity) => (
TSX],
    ["<div className={'bg-gray-700'}>", '<div className="hk-events">'],
]);
hurakanEdit('components/dashboard/activity/ActivityLogContainer.tsx', [
    ["<PageContentBlock title={'Account Activity Log'}>", <<<'TSX'
<PageContentBlock title={'Account Activity Log'}>
            <section className="hk-account-activity">
                <h2>Account Activity</h2>
                <p>Recent account security and authentication events are recorded here.</p>
            </section>
TSX],
]);
hurakanEdit('components/server/network/AllocationRow.tsx', [
    ["placeholder={'Notes'}", 'aria-label="Allocation notes" placeholder="Allocation notes (saved automatically)"'],
]);
hurakanEdit('components/server/schedules/ScheduleContainer.tsx', [
    [<<<'TSX'
                    <Can action={'schedule.create'}>
                        <div css={tw`mt-8 flex justify-end`}>
                            <EditScheduleModal visible={visible} onModalDismissed={() => setVisible(false)} />
                            <Button type={'button'} onClick={() => setVisible(true)}>
                                Create schedule
                            </Button>
                        </div>
                    </Can>
TSX, '                    {/* Schedule actions are above the list. */}'],
    ['{schedules.length === 0 ? (', <<<'TSX'
<Can action={'schedule.create'}>
                        <div className="hk-list-actions">
                            <EditScheduleModal visible={visible} onModalDismissed={() => setVisible(false)} />
                            <Button type={'button'} onClick={() => setVisible(true)}>Create Schedule</Button>
                        </div>
                    </Can>
                    {schedules.length === 0 ? (
TSX],
]);
hurakanEdit('components/server/users/UsersContainer.tsx', [
    [<<<'TSX'
            <Can action={'user.create'}>
                <div css={tw`flex justify-end mt-6`}>
                    <AddSubuserButton />
                </div>
            </Can>
TSX, '            {/* Invitations are above the list. */}'],
    ['{!subusers.length ? (', <<<'TSX'
<Can action={'user.create'}>
                <div className="hk-list-actions"><AddSubuserButton /></div>
            </Can>
            {!subusers.length ? (
TSX],
]);
hurakanEdit('components/server/startup/StartupContainer.tsx', [
    ['<p css={tw`font-mono bg-neutral-900 rounded py-2 px-4`}>', '<p className="hk-invocation" css={tw`font-mono bg-neutral-900 rounded py-2 px-4`}>'],
    ["<TitledGreyBox title={'Docker Image'}", "<TitledGreyBox title={'Runtime Image'}"],
    ['>Variables</h3>', '>Variables</h3><p className="hk-autosave">Editable variables save automatically after you make a change.</p>'],
]);
hurakanEdit('components/server/files/FileDropdownMenu.tsx', [
    ["import DropdownMenu from '@/components/elements/DropdownMenu';", "import DropdownMenu from '@/components/hurakan/FileMenu';"],
    ['const StyledRow = styled.div', 'const StyledRow = styled.button'],
    ['interface RowProps extends React.HTMLAttributes<HTMLDivElement>', 'interface RowProps extends React.HTMLAttributes<HTMLButtonElement>'],
    ['<StyledRow {...props}>', '<StyledRow type="button" className={props.$danger ? "hk-delete" : undefined} {...props}>'],
    ['<div css={tw`px-4 py-2 hover:text-white`} onClick={onClick}>', '<div className="hk-file-toggle">'],
    ['<FontAwesomeIcon icon={faEllipsisH} />', '<button type="button" aria-label={"Actions for " + file.name} onClick={onClick}><FontAwesomeIcon icon={faEllipsisH} /></button>'],
]);
hurakanEdit('components/server/files/FileObjectRow.tsx', [
    ["import FileDropdownMenu from", "import ImagePreview, { isImage } from '@/components/hurakan/ImagePreview';\nimport FileDropdownMenu from"],
    ['const match = useRouteMatch();', <<<'TSX'
const match = useRouteMatch();
    if (canReadContents && isImage(file)) {
        return <ImagePreview className={styles.details} path={join(directory, file.name)} name={file.name}>{children}</ImagePreview>;
    }
TSX],
    ['className={styles.file_row}', 'className={styles.file_row + " hk-file-row"}'],
    [["import Icon from '@/components/hurakan/Icon';", <<<'TSX'
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faFileAlt, faFileArchive, faFileImport, faFolder } from '@fortawesome/free-solid-svg-icons';
TSX], "import FileIcon from '@/components/hurakan/FileIcon';"],
    [[<<<'TSX'
                {file.isFile ? (
                    <FontAwesomeIcon
                        icon={file.isSymlink ? faFileImport : file.isArchiveType() ? faFileArchive : faFileAlt}
                    />
                ) : (
                    <FontAwesomeIcon icon={faFolder} />
                )}
TSX, <<<'TSX'
                <Icon name={!file.isFile ? 'folder' : file.isSymlink ? 'external' : file.isArchiveType() ? 'archive' : file.isEditable() ? 'file' : 'binary'}/>
TSX, <<<'TSX'
                <Icon name={!file.isFile ? 'folder' : file.isSymlink ? 'external' : isImage(file) ? 'image' : file.isArchiveType() ? 'archive' : file.isEditable() ? 'file' : 'binary'}/>
TSX], '                <FileIcon name={file.name} file={file}/>'],
    ['{file.name}</div>', <<<'TSX'
{file.name}</div>
            <code className="hk-file-mode">{file.mode}</code>
TSX],
]);
hurakanEdit('components/server/backups/BackupContainer.tsx', [
    ["import CreateBackupButton from '@/components/server/backups/CreateBackupButton';", "import BackupForm from '@/components/hurakan/BackupForm';"],
    ['<Pagination data={backups}', "<Can action={'backup.create'}><BackupForm/></Can>\n            <Pagination data={backups}"],
    [<<<'TSX'
            <Can action={'backup.create'}>
                <div css={tw`mt-6 sm:flex items-center justify-end`}>
                    {backupLimit > 0 && backups.backupCount > 0 && (
                        <p css={tw`text-sm text-neutral-300 mb-4 sm:mr-6 sm:mb-0`}>
                            {backups.backupCount} of {backupLimit} backups have been created for this server.
                        </p>
                    )}
                    {backupLimit > 0 && backupLimit > backups.backupCount && (
                        <CreateBackupButton css={tw`w-full sm:w-auto`} />
                    )}
                </div>
            </Can>
TSX, '            {/* The inline form above the list handles backup quotas. */}'],
]);
hurakanEdit('components/auth/LoginCheckpointContainer.tsx', [
    ['import { Link, RouteComponentProps }', 'import { Link, RouteComponentProps, useLocation }'],
    ['const LoginCheckpointContainer = () => {', <<<'TSX'
const LoginCheckpointContainer = () => {
    const emailCode = useLocation<{ token?: string }>().state?.token?.startsWith('hk-email-');
TSX],
    ["title={'Device Checkpoint'}", "title={emailCode ? 'Check your email' : 'Device Checkpoint'}"],
    ["title={isMissingDevice ?", "title={emailCode ? 'Email verification code' : isMissingDevice ?"],
    ["description={\n                        isMissingDevice", <<<'TSX'
description={
                        emailCode ? 'Enter the six-digit code we sent you. It expires in five minutes. To request another code, return to login after one minute.' : isMissingDevice
TSX],
    ["<div css={tw`mt-6 text-center`}>\n                <span", "<div hidden={emailCode} css={tw`mt-6 text-center`}>\n                <span"],
]);

hurakanEdit('components/auth/LoginContainer.tsx', [
    ["title={'Login to Continue'}", "title={'Sign in'}"],
    ["label={'Username or Email'}", "label={'Username or email'} id=\"hk-user\" autoComplete=\"username\" placeholder=\"Username or email\"", 'id="hk-user"'],
    ["                    Login\n", "                    Sign in\n", '                    Sign in'],
    ['const [token, setToken]', "const [reveal, setReveal] = useState(false);\n    const [token, setToken]"],
    ["<Field light type={'password'} label={'Password'} name={'password'} disabled={isSubmitting} />", <<<'TSX'
<div className="hk-password">
                            <Field light type={reveal ? 'text' : 'password'} label={'Password'} name={'password'} autoComplete="current-password" disabled={isSubmitting}/>
                            <button type="button" aria-pressed={reveal} onClick={() => setReveal(value => !value)}>{reveal ? 'Hide' : 'Show'}</button>
                        </div>
TSX, '<div className="hk-password">'],
    ["import login from '@/api/auth/login';", "import HurakanIcon from '@/components/hurakan/Icon';\nimport login from '@/api/auth/login';"],
    ['placeholder="Username or email"', 'placeholder="name@example.com"'],
    ['id="hk-user" autoComplete="username"', 'id="hk-user" autoComplete="username" spellCheck={false}'],
    ["                    Sign in\n", "                    Sign in <HurakanIcon name=\"arrow-right\"/>\n"],
    ['<div className="hk-password">', <<<'TSX'
<div className="hk-password">
                            <Link className="hk-reset-link" to="/auth/password">Forgot password?</Link>
TSX],
    ['autoComplete="current-password"', 'autoComplete="current-password" placeholder="Enter your password"'],
    ["{reveal ? 'Hide' : 'Show'}", <<<'TSX'
<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7">
                                <path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3"/>
                                {reveal && <path d="M3 3L21 21"/>}
                            </svg>
TSX],
    ['aria-pressed={reveal}', 'aria-label="Show password" aria-pressed={reveal}'],
    [<<<'TSX'
                    <div css={tw`mt-6 text-center`}>
                        <Link
                            to={'/auth/password'}
                            css={tw`text-xs text-neutral-500 tracking-wide no-underline uppercase hover:text-neutral-600`}
                        >
                            Forgot password?
                        </Link>
                    </div>
TSX, '                    {/* Password recovery is next to the password label. */}', 'id="hurakan-register"'],
    ['                    {/* Password recovery is next to the password label. */}', <<<'TSX'
                    {registrationUrl && (
                        <a id="hurakan-register" href={registrationUrl}>Create account</a>
                    )}
TSX],
    ["import login from '@/api/auth/login';", "import login from '@/api/auth/login';\n\nconst registrationUrl = document.querySelector<HTMLMetaElement>('meta[name=hurakan-registration]')?.content;"],
]);
hurakanEdit('components/auth/ForgotPasswordContainer.tsx', [
    ["title={'Request Password Reset'}", "title={'Forgot password?'}"],
    ["type={'email'}", "type={'email'}\n                        placeholder=\"name@example.com\""],
]);

hurakanEdit('components/server/console/PowerButtons.tsx', [
    ['<div className={className}>', '<div className={"power-controls " + (className || "")}>'],
    ["disabled={status !== 'offline'}", "data-signal=\"start\" disabled={status !== 'offline'}"],
    ["className={'flex-1'} disabled={!status}", "className={'flex-1'} data-signal=\"restart\" disabled={!status}"],
    ["disabled={status === 'offline'}", "data-signal=\"stop\" disabled={status === 'offline'}"],
]);

hurakanEdit('components/elements/TitledGreyBox.tsx', [
    ['className={className}', 'className={"hk-panel " + (className || "")}'],
]);
hurakanEdit('components/elements/GreyRowBox.tsx', [
    ['styled.div<', "styled.div.attrs({ className: 'hk-row' as string })<"],
]);

hurakanEdit('components/server/console/chart.ts', [
    ['import { DeepPartial }', "import { preferences } from '@/components/hurakan/preferences';\nimport { DeepPartial }"],
    ['fill: true,', "fill: preferences.graphs !== 'line',"],
]);
hurakanEdit('components/server/console/StatGraphs.tsx', [
    ["import { Line } from 'react-chartjs-2';", <<<'TSX'
import { Line, Bar } from 'react-chartjs-2';
import { BarElement, Chart as ChartJS } from 'chart.js';
import { preferences } from '@/components/hurakan/preferences';
ChartJS.register(BarElement);
const ResourceGraph = preferences.graphs === 'bar' ? Bar as unknown as typeof Line : Line;
TSX],
    ['<Line {...cpu.props}', '<ResourceGraph {...cpu.props}'],
    ['<Line {...memory.props}', '<ResourceGraph {...memory.props}'],
    ['<Line {...network.props}', '<ResourceGraph {...network.props}'],
]);
$powerHandlers = [
    <<<'TSX'
const handlePowerChangeEvent = (state: string) =>
        terminal.writeln(TERMINAL_PRELUDE + 'Server marked as ' + state + '...\u001b[0m');
TSX,
    <<<'TSX'
const handlePowerChangeEvent = (state: string) => {
        const tone = state === 'running' ? '52;211;153' : state === 'offline' ? '148;163;184' : '251;191;36';
        terminal.writeln(TERMINAL_PRELUDE + 'Server marked as \u001b[38;2;' + tone + 'm' + state + '\u001b[0m.');
    };
TSX,
    <<<'TSX'
const handlePowerChangeEvent = (state: string) => {
        const time = new Date().toTimeString().slice(0, 8);
        const tone = state === 'running' ? '52;211;153' : state === 'offline' ? '180;189;214' :
            state === 'starting' ? '125;211;252' : '251;191;36';
        const label = state.charAt(0).toUpperCase() + state.slice(1);
        terminal.writeln(
            '\u001b[38;2;148;163;184m' + time + '\u001b[0m  ' + TERMINAL_PRELUDE +
            '\u001b[38;2;' + tone + 'm● ' + label + '\u001b[0m'
        );
    };
TSX,
];
$powerLogger = 'const handlePowerChangeEvent = createPowerLogger(terminal, TERMINAL_PRELUDE);';
hurakanEdit('components/server/console/Console.tsx', [
    ["import { FitAddon }", "import { highlightLog } from '@/components/hurakan/ConsoleTools';\nimport { FitAddon }", 'import { highlightLog }'],
    ["(prelude ? TERMINAL_PRELUDE : '') + line.replace", "(prelude ? TERMINAL_PRELUDE : '') + highlightLog(line).replace"],
    ["import React", "import { prompt as terminalPrompt, terminalOptions } from '@/components/hurakan/preferences';\nimport React"],
    ['new Terminal({ ...terminalProps })', 'new Terminal({ ...terminalProps, ...terminalOptions })'],
    ['const command = e.currentTarget.value;', <<<'TSX'
if (e.key === 'Enter') sendCommand(e.currentTarget);
    };

    const sendCommand = (input: HTMLInputElement) => {
        const command = input.value;
TSX],
    ["if (e.key === 'Enter' && command.length > 0)", 'if (canSendCommands && connected && command.length > 0)'],
    ["e.currentTarget.value = '';", "input.value = '';"],
    ["placeholder={'Type a command...'}", 'placeholder="Enter a command (Up/Down for history)"'],
    [<<<'TSX'
                        <ChevronDoubleRightIcon className={'w-4 h-4'} />
                    </div>
TSX, <<<'TSX'
                        <ChevronDoubleRightIcon className={'w-4 h-4'} />
                    </div>
                    <button type="button" className="hk-send" disabled={!connected || !instance} onClick={e => {
                        const input = e.currentTarget.parentElement?.querySelector('input');
                        if (input) { sendCommand(input); input.focus(); }
                    }}>Send →</button>
TSX],
    ["import { FitAddon }", "import ConsoleTools from '@/components/hurakan/ConsoleTools';\nimport { FitAddon }", 'import ConsoleTools, { createPowerLogger }'],
    ["import ConsoleTools from", "import ConsoleTools, { createPowerLogger } from"],
    [["background: th`colors.black`.toString(),", "background: '#080a14',"], "background: 'rgba(0, 0, 0, 0)',"],
    ["fontSize: 12,\n    fontFamily: th('fontFamily.mono'),", <<<'TSX'
fontSize: 13,
    lineHeight: 1.65,
    fontFamily: "'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace",
TSX, 'fontFamily: "\'JetBrains Mono\''],
    ["fontSize: 13,\n    lineHeight: 1.65,", "fontSize: 14,\n    lineHeight: 1.45,"],
    ["cursor: 'transparent',", "cursor: 'transparent',\n    foreground: '#eef0f8',"],
    [[<<<'TSX'
const TERMINAL_PRELUDE = '\u001b[1m\u001b[33mcontainer@pterodactyl~ \u001b[0m';
TSX, <<<'TSX'
const TERMINAL_PRELUDE = '\u001b[38;2;155;168;255m[Hurakan Wings Daemon]\u001b[0m ';
TSX, <<<'TSX'
const wingsLabel = '\u001b[48;2;34;41;70;38;2;181;191;255m WINGS \u001b[0m';
    const TERMINAL_PRELUDE = wingsLabel + '  ';
TSX, <<<'TSX'
const TERMINAL_PRELUDE = '\u001b[38;2;155;168;255mhurakan@wings\u001b[38;2;125;211;252m:~\u001b[0m$ ';
TSX
    ], 'const TERMINAL_PRELUDE = terminalPrompt;'],
    [$powerHandlers, $powerLogger],
    ['const fitAddon = new FitAddon();', 'const fitAddon = useMemo(() => new FitAddon(), []);'],
    ['const [historyIndex, setHistoryIndex]', <<<'TSX'
useEffect(() => {
        if (!ref.current || typeof ResizeObserver === 'undefined') return;
        const observer = new ResizeObserver(() => {
            if (terminal.element && ref.current?.clientWidth) fitAddon.fit();
        });
        observer.observe(ref.current);
        return () => observer.disconnect();
    }, [terminal, fitAddon]);
    const [historyIndex, setHistoryIndex]
TSX],
    ['<SpinnerOverlay visible={!connected}', <<<'TSX'
<ConsoleTools terminal={terminal} serverId={serverId}/>
            <SpinnerOverlay visible={!connected}
TSX, '<ConsoleTools terminal={terminal} serverId={serverId}/>'],
]);

// Keep Panel route definitions and Can wrappers as the single permission source.
foreach (['Server', 'Dashboard'] as $router) {
    $file = 'resources/scripts/routers/' . $router . 'Router.tsx';
    $dos = str_contains($changes[$file], "\r\n");
    $view = str_replace("\r\n", "\n", $changes[$file]);
    if (!str_contains($view, 'import { NavLabel }')) {
        $view = "import { NavLabel } from '@/components/hurakan/Navigation';\n" . $view;
    }
    $view = str_replace('exact={route.exact}>', 'exact={route.exact} title={route.name}>', $view);
    $view = str_replace('exact={exact}>', 'exact={exact} title={name}>', $view);
    $view = preg_replace('/^( +)\\{(route\\.name|name)\\}\\r?$/m', '$1<NavLabel name={$2}/>', $view);
    $changes[$file] = $dos ? str_replace("\n", "\r\n", $view) : $view;
}
