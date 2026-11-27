import { BurndownChart } from './BurndownChart.js';

/*
 * A project page's entry module.
 */

let chartElement = document.querySelector(".burndown-chart");

if (!(chartElement instanceof HTMLElement))
{
    throw new Error("The project page is missing its .burndown-chart element.");
}

new BurndownChart(chartElement);
