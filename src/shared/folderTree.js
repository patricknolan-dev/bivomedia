/**
 * Folder tree walkers. PHP sends nodes as
 * { id, parent_id, name, color, item_count, children: [...] } with string
 * ids, so ids are compared through safeInt().
 */
// Local copy: utils.js imports this module, so importing it back is a cycle.
const safeInt = (value) => {
    const n = parseInt(value, 10);
    return Number.isNaN(n) ? 0 : n;
};

/**
 * Depth-first, parents before children.
 *
 * @param {Array}    nodes
 * @param {Function} visit   (node, depth, parents) — parents run root → parent.
 * @param {number}   [depth]
 * @param {Array}    [parents]
 */
export function walkTree(nodes, visit, depth = 0, parents = []) {
    for (const node of nodes || []) {
        visit(node, depth, parents);
        if (node.children && node.children.length) {
            walkTree(node.children, visit, depth + 1, parents.concat(node));
        }
    }
}

/**
 * The tree as a list, in walk order, each node through `map`.
 *
 * @param {Array}    nodes
 * @param {Function} [map] (node, depth, parents) → list entry; identity by default.
 * @returns {Array}
 */
export function flattenTree(nodes, map = (node) => node) {
    const out = [];
    walkTree(nodes, (node, depth, parents) => out.push(map(node, depth, parents)));
    return out;
}

/**
 * id (number) → node.
 *
 * @param {Array} nodes
 * @returns {Map<number, Object>}
 */
export function indexTree(nodes) {
    const index = new Map();
    walkTree(nodes, (node) => index.set(safeInt(node.id), node));
    return index;
}

/**
 * The ancestors of a folder, root first, not including the folder itself.
 * A parent that is not in the index (or a cycle) ends the chain.
 *
 * @param {number|string}       id
 * @param {Map<number, Object>} index From indexTree().
 * @returns {Object[]}
 */
export function ancestorsOf(id, index) {
    const chain = [];
    const seen = new Set([safeInt(id)]);
    let current = index.get(safeInt(id));

    while (current) {
        const parentId = safeInt(current.parent_id);
        if (parentId <= 0 || seen.has(parentId)) break;
        seen.add(parentId);
        current = index.get(parentId);
        if (current) chain.unshift(current);
    }

    return chain;
}
