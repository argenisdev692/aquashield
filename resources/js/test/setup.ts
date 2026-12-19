/**
 * Browser APIs that jsdom does not implement and the app's libraries call.
 * Suites in the default `node` environment have no `Document`, so nothing runs.
 */
if (typeof Document !== 'undefined') {
    // dnd kit reads both to measure a sortable row that is animating to its place.
    for (const target of [Document.prototype, Element.prototype]) {
        if (!('getAnimations' in target)) {
            Object.defineProperty(target, 'getAnimations', {
                configurable: true,
                value: (): Animation[] => [],
            });
        }
    }
}
