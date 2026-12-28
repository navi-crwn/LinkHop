// <label x-label>: ties the label to the field that stands with it in the same box, so a screen reader reads its
// name and a click on it goes to the field. Also for rows that are added later (x-for), where a fixed id would repeat.
let uid = 0;

export default function (Alpine) {
    Alpine.directive('label', (el) => {
        const field = el.parentElement?.querySelector('input:not([type="hidden"]), select, textarea');
        if (!field) return;
        field.id ||= `field-${++uid}`;
        el.htmlFor = field.id;
    });
}
