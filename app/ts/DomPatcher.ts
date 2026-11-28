/**
 * Updates elements on the page in place, to match freshly built ones, changing only the text and attributes that
 * differ, rather than replacing them. The elements that stay keep everything the browser knows about them: which one
 * has focus, which the mouse is over, a selection of their text, and an open tooltip. So a list that's redrawn every
 * few seconds from the server's JSON never flickers or loses what the user is doing.
 *
 * Children are matched by their data-key attribute where they have one (e.g. a pipeline's ID), so a list whose items
 * come and go, or change order, keeps each item's element, and otherwise by their position among their unkeyed
 * siblings. Only attributes are compared, so it suits elements whose state is all in their attributes and text (e.g.
 * a button's disabled attribute), not form fields that the user types into, whose value is a property.
 */
export class DomPatcher
{
    /**
     * Make a parent's children match the given nodes, in their order, reusing the parent's existing children wherever
     * they match, and patching them to match.
     *
     * @param parent - the element whose children to update, e.g. a list.
     * @param newChildren - the nodes it should have, freshly built. Those that don't match an existing child are put in
     * the parent as they are.
     */
    public static patchChildren(parent : Node, newChildren : Array<Node>) : void
    {
        let oldByKey = new Map<string, Node>();
        let oldUnkeyed : Array<Node> = [];

        for (let child of Array.from(parent.childNodes))
        {
            let key = DomPatcher.readKey(child);

            if (key === null)
            {
                oldUnkeyed.push(child);
            }
            else
            {
                oldByKey.set(key, child);
            }
        }

        let wantedNodes : Array<Node> = [];
        let unkeyedIndex = 0;

        for (let newChild of newChildren)
        {
            let key = DomPatcher.readKey(newChild);
            let match : Node | null = null;

            if (key === null)
            {
                match = oldUnkeyed[unkeyedIndex] ?? null;
                unkeyedIndex++;
            }
            else
            {
                match = oldByKey.get(key) ?? null;
                oldByKey.delete(key);
            }

            if (match !== null && DomPatcher.isSameKind(match, newChild))
            {
                DomPatcher.patchNode(match, newChild);
                wantedNodes.push(match);
            }
            else
            {
                wantedNodes.push(newChild);
            }
        }

        // Only nodes that are out of place are moved, so those that are already where they should be are untouched.
        for (let index = 0; index < wantedNodes.length; index++)
        {
            let current = parent.childNodes[index] ?? null;

            if (current !== wantedNodes[index])
            {
                parent.insertBefore(wantedNodes[index], current);
            }
        }

        while (parent.childNodes.length > wantedNodes.length)
        {
            parent.removeChild(parent.childNodes[parent.childNodes.length - 1]);
        }
    }


    /**
     * Make a node match another of the same kind: a text node's text, or an element's attributes and children.
     */
    private static patchNode(oldNode : Node, newNode : Node) : void
    {
        if (oldNode instanceof Element && newNode instanceof Element)
        {
            DomPatcher.patchAttributes(oldNode, newNode);
            DomPatcher.patchChildren(oldNode, Array.from(newNode.childNodes));
        }
        else if (oldNode.nodeValue !== newNode.nodeValue)
        {
            oldNode.nodeValue = newNode.nodeValue;
        }
    }


    private static patchAttributes(oldElement : Element, newElement : Element) : void
    {
        for (let attribute of Array.from(oldElement.attributes))
        {
            if (!newElement.hasAttribute(attribute.name))
            {
                oldElement.removeAttribute(attribute.name);
            }
        }

        for (let attribute of Array.from(newElement.attributes))
        {
            if (oldElement.getAttribute(attribute.name) !== attribute.value)
            {
                oldElement.setAttribute(attribute.name, attribute.value);
            }
        }
    }


    /**
     * Whether one node can be patched to match another: both text, or both the same type of element.
     */
    private static isSameKind(oldNode : Node, newNode : Node) : boolean
    {
        return (oldNode.nodeType === newNode.nodeType && oldNode.nodeName === newNode.nodeName);
    }


    private static readKey(node : Node) : string | null
    {
        return (node instanceof HTMLElement) ? (node.dataset.key ?? null) : null;
    }
}
